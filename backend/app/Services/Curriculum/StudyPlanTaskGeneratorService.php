<?php

namespace App\Services\Curriculum;

use App\Models\Chapter;
use App\Models\StudyPlan;
use App\Models\StudyPlanTask;
use App\Models\Topic;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class StudyPlanTaskGeneratorService
{
    /**
     * Generate tasks for a study plan.
     * Distributes study units evenly across all available slots from today to exam_date.
     */
    public function generate(StudyPlan $studyPlan): Collection
    {
        $plan = $studyPlan->load(['targets.course', 'targets.chapter', 'targets.topic', 'availabilities']);

        $availabilities = $plan->availabilities;
        $targets        = $plan->targets;

        if ($availabilities->isEmpty() || $targets->isEmpty()) {
            return collect();
        }

        // Build all available slots (date + time window) from today to exam_date
        $slots = $this->buildSlots($plan);

        if ($slots->isEmpty()) {
            return collect();
        }

        // Expand each target into atomic study units
        $units = $this->expandTargets($targets);

        if ($units->isEmpty()) {
            return collect();
        }

        // Distribute units across slots using round-robin
        $taskRows = $this->distributeUnitsToSlots($units, $slots, $plan->id);

        // Bulk insert tasks
        StudyPlanTask::insert($taskRows);

        return StudyPlanTask::where('study_plan_id', $plan->id)
            ->orderBy('scheduled_date')
            ->orderBy('start_time')
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Delete all pending tasks for the plan and regenerate.
     */
    public function regenerate(StudyPlan $studyPlan): Collection
    {
        StudyPlanTask::where('study_plan_id', $studyPlan->id)
            ->where('status', 'pending')
            ->delete();

        return $this->generate($studyPlan);
    }

    /**
     * Build a flat list of available [date, start_time, end_time, day_of_week] slots
     * from today until exam_date (or 30 days if no exam_date).
     */
    private function buildSlots(StudyPlan $plan): Collection
    {
        $availabilities = $plan->availabilities->keyBy(null)->groupBy('day_of_week');
        $start          = Carbon::today();
        $end            = $plan->exam_date
            ? Carbon::parse($plan->exam_date)->subDay()  // exclude exam day itself
            : Carbon::today()->addDays(30);

        if ($end->lt($start)) {
            return collect();
        }

        $slots = collect();
        $date  = $start->copy();

        while ($date->lte($end)) {
            $dayOfWeek = $date->dayOfWeek; // 0=Sun … 6=Sat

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
     * Expand each target into atomic study units with a label and the target id.
     *
     * Hierarchy expansion:
     *  course    → one unit per chapter in the course
     *  chapter   → one unit per topic in the chapter
     *  topic     → one unit (the topic itself)
     *  sub_topic → one unit (treated as a topic, referenced by sub_topic_id)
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
                            // Fallback: one unit for the whole course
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

                case 'sub_topic':
                    // sub_topic_id references topics table per existing convention
                    $refId = $target->sub_topic_id;
                    if ($refId) {
                        $topic = Topic::find($refId);
                        if ($topic) {
                            $units->push([
                                'target_id'   => $target->id,
                                'title'       => 'Study ' . $topic->topic_name,
                                'description' => 'Focus on sub-topic: ' . $topic->topic_name,
                            ]);
                        }
                    }
                    break;
            }
        }

        return $units;
    }

    /**
     * Distribute study units across slots using round-robin assignment.
     *
     * - If more slots than units: units cycle (same unit appears on multiple days).
     * - If more units than slots: multiple units are packed into a single slot,
     *   each sharing the same time window (order differentiates them within the slot).
     */
    private function distributeUnitsToSlots(Collection $units, Collection $slots, int $studyPlanId): array
    {
        $now      = now()->toDateTimeString();
        $rows     = [];
        $unitList = $units->values()->all();
        $unitCount = count($unitList);
        $slotCount = $slots->count();

        // Iterate over units and assign each to a slot using round-robin.
        // If units > slots: multiple units packed into the same slot (differentiated by `order`).
        // If slots > units: only the first N slots are used (one unit each).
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
