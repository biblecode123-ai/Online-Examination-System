<?php

namespace App\Services\Curriculum;

use App\Models\Blueprint;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\StudyPlan;
use App\Models\StudyPlanTask;
use App\Models\Topic;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BlueprintStudyPlanGeneratorService
{
    /**
     * Generate study plan targets and tasks for an entrance_exam plan.
     *
     * 1. Reads the stream config to find which subjects are required.
     * 2. Looks up Course records matching those subject names.
     * 3. Creates a StudyPlanTarget (target_type=course) for each found course.
     * 4. Expands chapters/topics from those courses into atomic study units.
     * 5. Distributes units across the plan's available time slots.
     */
    public function generateForEntranceExam(StudyPlan $studyPlan): Collection
    {
        $stream = $studyPlan->stream;

        if (! $stream) {
            return collect();
        }

        $subjectNames = config("entrance_exam.streams.{$stream}", []);

        if (empty($subjectNames)) {
            return collect();
        }

        // Look up courses by name (case-insensitive)
        $courses = Course::whereIn(
            \Illuminate\Support\Facades\DB::raw('LOWER(name)'),
            array_map('strtolower', $subjectNames)
        )->where('is_active', true)->get();

        if ($courses->isEmpty()) {
            return collect();
        }

        // Create study plan targets for each course
        $targets = $courses->map(fn (Course $course) => [
            'target_type' => 'course',
            'course_id'   => $course->id,
        ]);
        $studyPlan->targets()->createMany($targets->toArray());

        // Reload targets with relationships
        $studyPlan->load(['targets.course', 'availabilities']);

        $availabilities = $studyPlan->availabilities;
        $planTargets    = $studyPlan->targets;

        if ($availabilities->isEmpty() || $planTargets->isEmpty()) {
            return collect();
        }

        // Build available time slots from today to exam_date
        $slots = $this->buildSlots($studyPlan);

        if ($slots->isEmpty()) {
            return collect();
        }

        // Expand targets into atomic study units
        $units = $this->expandTargets($planTargets);

        if ($units->isEmpty()) {
            return collect();
        }

        // Distribute units across slots
        $taskRows = $this->distributeUnitsToSlots($units, $slots, $studyPlan->id);

        StudyPlanTask::insert($taskRows);

        return StudyPlanTask::where('study_plan_id', $studyPlan->id)
            ->orderBy('scheduled_date')
            ->orderBy('start_time')
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Generate study plan tasks for an exit_exam plan using the department's active blueprint.
     * Loads the blueprint, finds all courses in the department, creates targets, expands, distributes.
     */
    public function generateForExitExam(StudyPlan $studyPlan): Collection
    {
        $blueprint = Blueprint::where('department_id', $studyPlan->department_id)
            ->first();

        // Load all courses for the department
        $courses = Course::whereHas('departments', fn($q) => $q->where('departments.id', $studyPlan->department_id))
            ->where('is_active', true)
            ->get();

        if ($courses->isEmpty()) {
            return collect();
        }

        // Create study plan targets for each course
        $targets = $courses->map(fn (Course $course) => [
            'target_type' => 'course',
            'course_id'   => $course->id,
        ]);
        $studyPlan->targets()->createMany($targets->toArray());

        // Reload targets with relationships
        $studyPlan->load(['targets.course', 'availabilities']);

        $availabilities = $studyPlan->availabilities;
        $planTargets    = $studyPlan->targets;

        if ($availabilities->isEmpty() || $planTargets->isEmpty()) {
            return collect();
        }

        $slots = $this->buildSlots($studyPlan);

        if ($slots->isEmpty()) {
            return collect();
        }

        // If blueprint exists, weight the units by blueprint area weights
        $units = $blueprint
            ? $this->expandTargetsWithBlueprint($planTargets, $blueprint)
            : $this->expandTargets($planTargets);

        if ($units->isEmpty()) {
            return collect();
        }

        $taskRows = $this->distributeUnitsToSlots($units, $slots, $studyPlan->id);

        StudyPlanTask::insert($taskRows);

        return StudyPlanTask::where('study_plan_id', $studyPlan->id)
            ->orderBy('scheduled_date')
            ->orderBy('start_time')
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Build a flat list of available [date, start_time, end_time] slots
     * from today until exam_date (or 30 days if no exam_date).
     */
    private function buildSlots(StudyPlan $plan): Collection
    {
        $availabilities = $plan->availabilities->groupBy('day_of_week');
        $start          = Carbon::today();
        $end            = $plan->exam_date
            ? Carbon::parse($plan->exam_date)->subDay()
            : Carbon::today()->addDays(30);

        if ($end->lt($start)) {
            return collect();
        }

        $slots = collect();
        $date  = $start->copy();

        while ($date->lte($end)) {
            $dayOfWeek = $date->dayOfWeek;

            if ($availabilities->has($dayOfWeek)) {
                foreach ($availabilities[$dayOfWeek] as $avail) {
                    $slots->push([
                        'date'       => $date->toDateString(),
                        'start_time' => $avail->start_time,
                        'end_time'   => $avail->end_time,
                    ]);
                }
            }

            $date->addDay();
        }

        return $slots;
    }

    /**
     * Expand each target into atomic study units (same logic as StudyPlanTaskGeneratorService).
     */
    private function expandTargets(Collection $targets): Collection
    {
        $units = collect();

        foreach ($targets as $target) {
            switch ($target->target_type) {
                case 'course':
                    if ($target->course) {
                        $chapters = Chapter::where('course_id', $target->course_id)
                            ->where('is_active', true)
                            ->orderBy('order_index')
                            ->get();

                        if ($chapters->isEmpty()) {
                            $units->push([
                                'target_id'   => $target->id,
                                'title'       => 'Study ' . $target->course->name,
                                'description' => 'Cover full course: ' . $target->course->name,
                            ]);
                        } else {
                            foreach ($chapters as $chapter) {
                                $units->push([
                                    'target_id'   => $target->id,
                                    'title'       => $target->course->name . ' — ' . $chapter->name,
                                    'description' => 'Study chapter: ' . $chapter->name
                                        . ' (' . $target->course->name . ')',
                                ]);
                            }
                        }
                    }
                    break;

                case 'chapter':
                    if ($target->chapter) {
                        $topics = Topic::where('chapter_id', $target->chapter_id)
                            ->where('is_active', true)
                            ->get();

                        if ($topics->isEmpty()) {
                            $units->push([
                                'target_id'   => $target->id,
                                'title'       => 'Study ' . $target->chapter->name,
                                'description' => 'Cover full chapter: ' . $target->chapter->name,
                            ]);
                        } else {
                            foreach ($topics as $topic) {
                                $units->push([
                                    'target_id'   => $target->id,
                                    'title'       => $target->chapter->name . ' — ' . $topic->topic_name,
                                    'description' => 'Study topic: ' . $topic->topic_name
                                        . ' (Chapter: ' . $target->chapter->name . ')',
                                ]);
                            }
                        }
                    }
                    break;

                case 'topic':
                    if ($target->topic) {
                        $units->push([
                            'target_id'   => $target->id,
                            'title'       => 'Study ' . $target->topic->topic_name,
                            'description' => 'Focus on topic: ' . $target->topic->topic_name,
                        ]);
                    }
                    break;
            }
        }

        return $units;
    }

    /**
     * Expand targets weighted by blueprint area percentages.
     * Areas with higher weight_percentage get proportionally more study units.
     */
    private function expandTargetsWithBlueprint(Collection $targets, Blueprint $blueprint): Collection
    {
        // Start with the standard expansion
        $baseUnits = $this->expandTargets($targets);

        if ($baseUnits->isEmpty()) {
            return $baseUnits;
        }

        $blueprint->load('themes');
        $themes = $blueprint->themes;

        if ($themes->isEmpty()) {
            return $baseUnits;
        }

        // Sort themes by weight descending – higher weight themes get more repetitions
        $sortedThemes = $themes->sortByDesc('theme_share_percentage')->values();
        $maxWeight   = $sortedThemes->max('theme_share_percentage');

        if ($maxWeight <= 0) {
            return $baseUnits;
        }

        // Annotate each unit with a priority based on its theme weight
        // Units that match a blueprint theme name in their title get priority
        $weightedUnits = collect();
        foreach ($baseUnits as $unit) {
            $priority = 1;
            foreach ($sortedThemes as $theme) {
                if (stripos($unit['title'], $theme->name) !== false) {
                    // Scale: theme weight -> number of times this unit appears
                    $priority = max(1, (int) round($theme->theme_share_percentage / $maxWeight * 3));
                    break;
                }
            }
            // Repeat high-priority units to give them more study time
            for ($i = 0; $i < $priority; $i++) {
                $weightedUnits->push($unit);
            }
        }

        return $weightedUnits;
    }

    /**
     * Distribute study units across slots using round-robin.
     */
    private function distributeUnitsToSlots(Collection $units, Collection $slots, int $studyPlanId): array
    {
        $now       = now()->toDateTimeString();
        $rows      = [];
        $unitList  = $units->values()->all();
        $unitCount = count($unitList);
        $slotCount = $slots->count();

        $slotOrders = array_fill(0, $slotCount, 0);

        for ($i = 0; $i < $unitCount; $i++) {
            $slotIndex = $i % $slotCount;
            $slot      = $slots[$slotIndex];
            $unit      = $unitList[$i];
            $slotOrders[$slotIndex]++;

            $rows[] = [
                'study_plan_id'        => $studyPlanId,
                'study_plan_target_id' => $unit['target_id'],
                'title'                => $unit['title'],
                'description'          => $unit['description'],
                'scheduled_date'       => $slot['date'],
                'start_time'           => $slot['start_time'],
                'end_time'             => $slot['end_time'],
                'status'               => 'pending',
                'sort_order'            => $slotOrders[$slotIndex],
                'created_at'           => $now,
                'updated_at'           => $now,
            ];
        }

        return $rows;
    }
}
