<?php

namespace App\Services\Curriculum;

use App\Models\Blueprint;
use App\Models\BlueprintTheme;
use App\Models\BlueprintCourse;
use App\Models\BlueprintItemDistribution;
use App\Models\BlueprintOutcome;
use App\Models\BlueprintArea;
use App\Models\BlueprintCompetency;
use App\Models\Question;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

class BlueprintService
{
    /** Eager-load payload shared by tree() and show(): curriculum-referencing
     *  areas/competencies (the CMS structure builder) plus the legacy
     *  themes/courses/outcomes structure (study-plan weighting). */
    private function blueprintRelations(): array
    {
        return [
            'areas' => fn ($q) => $q->with([
                'course:id,code,name,slug',
                'competencies' => fn ($cq) => $cq->with([
                    'chapter:id,course_id,name',
                    'topic:id,chapter_id,name',
                    'subTopic:id,topic_id,name',
                ])->orderBy('order_index'),
            ])->orderBy('order_index'),
            'themes.courses' => function ($q) {
                $q->with([
                    'course:id,code,name,credit_hours,slug,description',
                    'itemDistribution',
                    'outcomes.chapter',
                    'outcomes.topic',
                    'outcomes.subtopic',
                ]);
            },
        ];
    }

    public function getBlueprintTree(int $departmentId): Collection
    {
        return Blueprint::where('department_id', $departmentId)
            ->with($this->blueprintRelations())
            ->get();
    }

    public function createBlueprint(array $data): Blueprint
    {
        return Blueprint::create($data);
    }

    public function updateBlueprint(int $id, array $data): Blueprint
    {
        $blueprint = Blueprint::findOrFail($id);
        $blueprint->update($data);
        return $blueprint;
    }

    public function deleteBlueprint(int $id): void
    {
        Blueprint::findOrFail($id)->delete();
    }

    public function getBlueprint(int $id): Blueprint
    {
        return Blueprint::with($this->blueprintRelations())->findOrFail($id);
    }

    // Theme CRUD
    public function createTheme(array $data): BlueprintTheme
    {
        return BlueprintTheme::create($data);
    }

    public function updateTheme(int $id, array $data): BlueprintTheme
    {
        $theme = BlueprintTheme::findOrFail($id);
        $theme->update($data);
        return $theme;
    }

    public function deleteTheme(int $id): void
    {
        BlueprintTheme::findOrFail($id)->delete();
    }

    // Blueprint Course CRUD
    public function createBlueprintCourse(array $data): BlueprintCourse
    {
        return BlueprintCourse::create($data);
    }

    public function updateBlueprintCourse(int $id, array $data): BlueprintCourse
    {
        $bc = BlueprintCourse::findOrFail($id);
        $bc->update($data);
        return $bc;
    }

    public function deleteBlueprintCourse(int $id): void
    {
        BlueprintCourse::findOrFail($id)->delete();
    }

    // Item Distribution CRUD
    public function upsertItemDistribution(int $blueprintCourseId, array $data): BlueprintItemDistribution
    {
        return BlueprintItemDistribution::updateOrCreate(
            ['blueprint_course_id' => $blueprintCourseId],
            $data
        );
    }

    // Area CRUD (curriculum-referencing: area = Course)
    public function createArea(array $data): BlueprintArea
    {
        return BlueprintArea::create($data);
    }

    public function updateArea(int $id, array $data): BlueprintArea
    {
        $area = BlueprintArea::findOrFail($id);
        $area->update($data);
        return $area;
    }

    public function deleteArea(int $id): void
    {
        BlueprintArea::findOrFail($id)->delete();
    }

    // Competency CRUD (curriculum-referencing: competency = Chapter/Topic/Subtopic)
    public function createCompetency(array $data): BlueprintCompetency
    {
        return BlueprintCompetency::create($data);
    }

    public function updateCompetency(int $id, array $data): BlueprintCompetency
    {
        $competency = BlueprintCompetency::findOrFail($id);
        $competency->update($data);
        return $competency;
    }

    public function deleteCompetency(int $id): void
    {
        BlueprintCompetency::findOrFail($id)->delete();
    }

    // Outcome CRUD
    public function createOutcome(array $data): BlueprintOutcome
    {
        return BlueprintOutcome::create($data);
    }

    public function updateOutcome(int $id, array $data): BlueprintOutcome
    {
        $outcome = BlueprintOutcome::findOrFail($id);
        $outcome->update($data);
        return $outcome;
    }

    public function deleteOutcome(int $id): void
    {
        BlueprintOutcome::findOrFail($id)->delete();
    }

    /**
     * Full pre-publish validation report for the areas/competencies structure.
     *
     * Runs the SAME rules the write endpoints enforce inline (course ∈
     * department, chapter ∈ area's course, topic ∈ chapter, subtopic ∈ topic,
     * one area per course, one competency per curriculum target, area weights
     * ≤ 100) over the entire stored tree — so legacy rows and rows mutated
     * through paths that skip a guard are caught before publishing.
     *
     * @return array{valid: bool, can_publish: bool, summary: array, issues: array}
     */
    public function validateBlueprint(int $blueprintId): array
    {
        $blueprint = Blueprint::with(['areas.course:id,code,name', 'areas.competencies.chapter:id,course_id,name', 'areas.competencies.topic:id,chapter_id,topic_name', 'areas.competencies.subTopic:id,topic_id,name'])
            ->findOrFail($blueprintId);

        $issues = [];
        $add = function (string $severity, string $category, string $message, array $refs = []) use (&$issues) {
            $issues[] = ['severity' => $severity, 'category' => $category, 'message' => $message] + $refs;
        };

        $departmentId = (int) $blueprint->department_id;
        $areas = $blueprint->areas;

        // ---- Reference integrity: areas -> curriculum ----
        $courseIds = $areas->pluck('course_id')->filter()->unique();
        $validCourseIds = $courseIds->isEmpty()
            ? collect()
            : \App\Models\Course::whereKey($courseIds)
                ->whereHas('departments', fn ($q) => $q->whereKey($departmentId))
                ->pluck('id');
        $validCourseIdSet = $validCourseIds->flip();

        foreach ($areas as $area) {
            if (empty($area->course_id)) {
                $add('error', 'reference', "Area \"{$area->name}\" has no course reference.", ['area_id' => $area->id, 'area_name' => $area->name]);
                continue;
            }
            if (! $validCourseIdSet->has($area->course_id)) {
                $add('error', 'reference', "Area \"{$area->name}\" references course #{$area->course_id} which does not exist or does not belong to this blueprint's department.", ['area_id' => $area->id, 'area_name' => $area->name]);
            }
        }

        // ---- Reference integrity: competencies -> curriculum ----
        $competencies = $areas->flatMap->competencies;
        $chapterIds = $competencies->pluck('chapter_id')->filter()->unique();
        $chapterCourseMap = $chapterIds->isEmpty()
            ? collect()
            : \App\Models\Chapter::whereKey($chapterIds)->pluck('course_id', 'id');
        $topicIds = $competencies->pluck('topic_id')->filter()->unique();
        $topicChapterMap = $topicIds->isEmpty()
            ? collect()
            : \App\Models\Topic::whereKey($topicIds)->pluck('chapter_id', 'id');
        $subTopicIds = $competencies->pluck('sub_topic_id')->filter()->unique();
        $subTopicTopicMap = $subTopicIds->isEmpty()
            ? collect()
            : \App\Models\SubTopic::whereKey($subTopicIds)->pluck('topic_id', 'id');

        foreach ($competencies as $comp) {
            $area = $areas->firstWhere('id', $comp->blueprint_area_id);
            $areaName = $area->name ?? "area #{$comp->blueprint_area_id}";
            $refs = ['competency_id' => $comp->id, 'area_id' => $comp->blueprint_area_id, 'area_name' => $areaName];
            $compLabel = $comp->chapter?->name ?: ($comp->name ?: "#{$comp->id}");

            if (empty($comp->chapter_id)) {
                $add('error', 'reference', "Item \"{$compLabel}\" in \"{$areaName}\" has no chapter reference.", $refs);
            } elseif (! $chapterCourseMap->has($comp->chapter_id)) {
                $add('error', 'reference', "Item \"{$compLabel}\" in \"{$areaName}\" references chapter #{$comp->chapter_id} which does not exist.", $refs);
            } elseif ($area && $area->course_id && (int) $chapterCourseMap->get($comp->chapter_id) !== (int) $area->course_id) {
                $add('error', 'hierarchy', "Item \"{$compLabel}\" references a chapter outside its area's course \"{$area->name}\".", $refs);
            }

            if (! empty($comp->topic_id)) {
                if (! $topicChapterMap->has($comp->topic_id)) {
                    $add('error', 'reference', "Item \"{$compLabel}\" in \"{$areaName}\" references topic #{$comp->topic_id} which does not exist.", $refs);
                } elseif ((int) $topicChapterMap->get($comp->topic_id) !== (int) $comp->chapter_id) {
                    $add('error', 'hierarchy', "Item \"{$compLabel}\" references a topic that does not belong to its chapter.", $refs);
                }
            }

            if (! empty($comp->sub_topic_id)) {
                if (! $subTopicTopicMap->has($comp->sub_topic_id)) {
                    $add('error', 'reference', "Item \"{$compLabel}\" in \"{$areaName}\" references subtopic #{$comp->sub_topic_id} which does not exist.", $refs);
                } elseif ((int) $subTopicTopicMap->get($comp->sub_topic_id) !== (int) $comp->topic_id) {
                    $add('error', 'hierarchy', "Item \"{$compLabel}\" references a subtopic that does not belong to its topic.", $refs);
                }
            }

            if ((int) ($comp->question_count ?? 0) <= 0) {
                $add('warning', 'content', "Item \"{$compLabel}\" in \"{$areaName}\" requires 0 questions.", $refs);
            }
        }

        // ---- Duplicates ----
        $seenAreas = [];
        foreach ($areas as $area) {
            if (! empty($area->course_id)) {
                $key = (int) $area->course_id;
                if (isset($seenAreas[$key])) {
                    $add('error', 'duplicate', "Two areas map the same course: \"{$seenAreas[$key]}\" and \"{$area->name}\".", ['area_id' => $area->id, 'area_name' => $area->name]);
                } else {
                    $seenAreas[$key] = $area->name;
                }
            }
        }

        $seenTargets = [];
        foreach ($competencies as $comp) {
            $area = $areas->firstWhere('id', $comp->blueprint_area_id);
            $areaName = $area->name ?? "area #{$comp->blueprint_area_id}";
            $key = implode(':', [(int) $comp->blueprint_area_id, (int) $comp->chapter_id, (int) $comp->topic_id, (int) $comp->sub_topic_id]);
            if (isset($seenTargets[$key])) {
                $add('error', 'duplicate', "\"{$areaName}\" maps the same curriculum target twice: \"{$seenTargets[$key]}\" and \"{$comp->name}\".", ['competency_id' => $comp->id, 'area_id' => $comp->blueprint_area_id, 'area_name' => $areaName]);
            } else {
                $seenTargets[$key] = $comp->name ?: ("#{$comp->id}");
            }
        }

        // ---- Weight distribution ----
        $weightSum = round((float) $areas->sum('weight_percentage'), 2);
        if ($areas->isNotEmpty() && $weightSum > 100.0) {
            $add('error', 'weights', "Area weights total {$weightSum}% — they cannot exceed 100%.");
        }

        // ---- Emptiness ----
        if ($areas->isEmpty()) {
            $add('error', 'structure', 'Blueprint has no areas mapped. Nothing will be tested.');
        } else {
            foreach ($areas as $area) {
                if ($area->competencies->isEmpty()) {
                    $add('warning', 'structure', "Area \"{$area->name}\" has no items mapped.", ['area_id' => $area->id, 'area_name' => $area->name]);
                }
            }
        }

        $errors = count(array_filter($issues, fn ($i) => $i['severity'] === 'error'));
        $warnings = count($issues) - $errors;

        return [
            'valid' => $errors === 0,
            'can_publish' => $errors === 0,
            'summary' => [
                'errors' => $errors,
                'warnings' => $warnings,
                'areas' => $areas->count(),
                'items' => $competencies->count(),
                'weight_total' => $weightSum,
            ],
            'issues' => $issues,
        ];
    }

    /**
     * Required-vs-available question inventory for the areas/competencies

        $totalItems = 0;
        $themeCoverage = [];

        foreach ($blueprint->themes as $theme) {
            $themeItems = 0;
            $courseCoverage = [];

            foreach ($theme->courses as $bc) {
                $dist = $bc->itemDistribution;
                $courseItems = $dist ? $dist->total_items : 0;
                $themeItems += $courseItems;

                $courseCoverage[] = [
                    'id' => $bc->id,
                    'course_name' => $bc->course->name ?? 'Unknown',
                    'weight_percentage' => $bc->weight_percentage,
                    'total_items' => $courseItems,
                    'cognitive_items' => $dist->cognitive_items ?? 0,
                    'affective_items' => $dist->affective_items ?? 0,
                    'psychomotor_items' => $dist->psychomotor_items ?? 0,
                    'outcomes_count' => $bc->outcomes_count ?? $bc->outcomes()->count(),
                ];
            }

            $totalItems += $themeItems;
            $themeCoverage[] = [
                'id' => $theme->id,
                'name' => $theme->name,
                'theme_share_percentage' => $theme->theme_share_percentage,
                'total_items' => $themeItems,
                'courses' => $courseCoverage,
            ];
        }

        return [
            'blueprint' => $blueprint->only(['id', 'name', 'academic_year_ec', 'published_date', 'compiled_by']),
            'total_items' => $totalItems,
            'themes' => $themeCoverage,
            'areas' => $this->getAreasInventory($blueprintId),
        ];
    }

    /**
     * Required-vs-available question inventory for the areas/competencies
     * structure the CMS builder manages.
     *
     * Required  = the competency's configured question_count.
     * Available = questions anchored to the competency's curriculum ref,
     *             matching at the most specific level present (subtopic,
     *             topic, chapter). Counts split into total and approved.
     *             Pivot-linked (blueprint_question) counts are reported
     *             separately as explicit_links.
     *
     * Computed with grouped aggregate queries — no per-row counting.
     */
    private function getAreasInventory(int $blueprintId): array
    {
        $areas = BlueprintArea::with(['competencies:id,blueprint_area_id,chapter_id,topic_id,sub_topic_id,name,question_count,learning_domain'])
            ->where('blueprint_id', $blueprintId)
            ->orderBy('order_index')
            ->get(['id', 'course_id', 'name', 'weight_percentage', 'is_active']);

        if ($areas->isEmpty()) {
            return [];
        }

        $competencyIds = $areas->flatMap->competencies->pluck('id')->all();
        $explicitCounts = $competencyIds
            ? DB::table('blueprint_question')->selectRaw('competency_id, COUNT(*) as total')
                ->whereIn('competency_id', $competencyIds)->groupBy('competency_id')
                ->pluck('total', 'competency_id')
            : collect();

        // One grouped query: questions joined through their curriculum anchor
        // (topic -> chapter -> course), bucketed per area/topic/subtopic.
        $rows = Question::query()
            ->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->join('chapters', 'chapters.id', '=', 'topics.chapter_id')
            ->join('blueprint_areas', 'blueprint_areas.course_id', '=', 'chapters.course_id')
            ->where('blueprint_areas.blueprint_id', $blueprintId)
            ->selectRaw('blueprint_areas.id as area_id, questions.sub_topic_id, questions.topic_id, questions.approved, COUNT(*) as total')
            ->groupBy('blueprint_areas.id', 'questions.sub_topic_id', 'questions.topic_id', 'questions.approved')
            ->get();

        // buckets[areaId][topicId][subTopicId or 0] = [all => n, approved => n]
        $buckets = [];
        foreach ($rows as $row) {
            $subKey = $row->sub_topic_id ?? 0;
            $buckets[$row->area_id][$row->topic_id][$subKey] ??= ['all' => 0, 'approved' => 0];
            $buckets[$row->area_id][$topicKey][$subKey]['all'] += $row->total;
            if ($row->approved) {
                $buckets[$row->area_id][$topicKey][$subKey]['approved'] += $row->total;
            }
        }

        // Chapters of every referenced competency — needed to expand
        // chapter-anchored competencies into their topic buckets.
        $chapterIds = $areas->flatMap->competencies->pluck('chapter_id')->filter()->unique()->values()->all();
        $chapterTopics = $chapterIds
            ? DB::table('topics')->whereIn('chapter_id', $chapterIds)->get(['id', 'chapter_id'])->groupBy('chapter_id')
            : collect();

        return $areas->map(function (BlueprintArea $area) use ($buckets, $chapterTopics, $explicitCounts) {
            $areaBuckets = $buckets[$area->id] ?? [];

            $competencies = $area->competencies->map(function ($c) use ($areaBuckets, $chapterTopics, $explicitCounts) {
                $all = 0;
                $approved = 0;

                if ($c->topic_id !== null) {
                    // Topic-level match: this topic's subtopic buckets plus
                    // questions directly on the topic (sub_topic_id null).
                    foreach ($areaBuckets[$c->topic_id] ?? [] as $subCounts) {
                        $all += $subCounts['all'];
                        $approved += $subCounts['approved'];
                    }
                } elseif ($c->chapter_id !== null) {
                    // Chapter-level match: aggregate the buckets of every
                    // topic registered under the chapter.
                    foreach ($chapterTopics->get($c->chapter_id, collect()) as $t) {
                        foreach ($areaBuckets[$t->id] ?? [] as $subCounts) {
                            $all += $subCounts['all'];
                            $approved += $subCounts['approved'];
                        }
                    }
                }

                return [
                    'id' => $c->id,
                    'name' => $c->name,
                    'learning_domain' => $c->learning_domain,
                    'required_questions' => (int) $c->question_count,
                    'available_questions' => $all,
                    'available_approved' => $approved,
                    'explicit_links' => (int) ($explicitCounts[$c->id] ?? 0),
                ];
            });

            return [
                'id' => $area->id,
                'name' => $area->name,
                'course_id' => $area->course_id,
                'weight_percentage' => $area->weight_percentage,
                'is_active' => (bool) $area->is_active,
                'required_questions' => (int) $competencies->sum('required_questions'),
                'available_questions' => (int) $competencies->sum('available_questions'),
                'competencies' => $competencies->all(),
            ];
        })->all();
    }
}
