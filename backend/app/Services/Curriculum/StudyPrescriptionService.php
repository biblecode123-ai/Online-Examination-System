<?php

namespace App\Services\Curriculum;

use App\Models\StudyPrescription;
use App\Models\StudentWeaknessSnapshot;
use App\Models\StudyMaterial;
use App\Models\Question;
use App\Models\Topic;
use Illuminate\Support\Collection;

class StudyPrescriptionService
{
    public function __construct(
        private WeaknessDetectionService $weaknessService
    ) {}

    public function generatePrescription(int $userId): StudyPrescription
    {
        $this->weaknessService->takeSnapshot($userId);

        $weakAreas = StudentWeaknessSnapshot::where('user_id', $userId)
            ->where('classification', 'weak')
            ->orderBy('score')
            ->get();

        $averageAreas = StudentWeaknessSnapshot::where('user_id', $userId)
            ->where('classification', 'average')
            ->orderBy('score')
            ->get();

        $strongAreas = StudentWeaknessSnapshot::where('user_id', $userId)
            ->where('classification', 'strong')
            ->orderBy('score', 'desc')
            ->get();

        $allAreas = collect()->merge($weakAreas)->merge($averageAreas)->merge($strongAreas);
        $overallScore = $allAreas->avg('score');

        $weakAreaData = $weakAreas->map(fn ($a) => [
            'type' => $a->analyzed_type,
            'id' => $a->reference_id,
            'name' => $a->reference_name,
            'score' => $a->score,
            'classification' => $a->classification,
        ]);

        $strongAreaData = $strongAreas->map(fn ($a) => [
            'type' => $a->analyzed_type,
            'id' => $a->reference_id,
            'name' => $a->reference_name,
            'score' => $a->score,
            'classification' => $a->classification,
        ]);

        $recommendedNotes = $this->getRecommendedNotes($weakAreas, $averageAreas);
        $recommendedQuestions = $this->getRecommendedQuestions($weakAreas);
        $recommendedTopics = $this->getRecommendedTopics($weakAreas);

        $estimatedMinutes = $this->calculateEstimatedMinutes($recommendedNotes, $recommendedQuestions, $recommendedTopics);

        return StudyPrescription::create([
            'user_id' => $userId,
            'title' => 'Study Prescription - ' . now()->format('M d, Y'),
            'overall_score' => round($overallScore ?? 0, 2),
            'weak_areas' => $weakAreaData,
            'strong_areas' => $strongAreaData,
            'recommended_notes' => $recommendedNotes,
            'recommended_questions' => $recommendedQuestions,
            'recommended_topics' => $recommendedTopics,
            'estimated_study_minutes' => $estimatedMinutes,
            'status' => 'active',
            'generated_at' => now(),
        ]);
    }

    public function getLatestPrescription(int $userId): ?StudyPrescription
    {
        return StudyPrescription::where('user_id', $userId)
            ->where('status', 'active')
            ->latest()
            ->first();
    }

    public function getPrescriptionHistory(int $userId): Collection
    {
        return StudyPrescription::where('user_id', $userId)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function markPrescriptionCompleted(int $id): void
    {
        StudyPrescription::findOrFail($id)->update(['status' => 'completed']);
    }

    private function getRecommendedNotes(Collection $weakAreas, Collection $averageAreas): array
    {
        $notes = collect();

        foreach ($weakAreas->merge($averageAreas) as $area) {
            $query = StudyMaterial::where('is_active', true);

            if ($area->analyzed_type === 'topic') {
                $query->where('topic_id', $area->reference_id);
            } elseif ($area->analyzed_type === 'chapter') {
                $query->where('chapter_id', $area->reference_id);
            } elseif ($area->analyzed_type === 'course') {
                $query->where('course_id', $area->reference_id);
            }

            $matching = $query->limit(3)->get();
            foreach ($matching as $note) {
                $notes->push([
                    'study_material_id' => $note->id,
                    'title' => $note->title,
                    'type' => $note->type,
                    'relevance' => "Recommended for: {$area->reference_name} ({$area->classification})",
                ]);
            }
        }

        return $notes->unique('study_material_id')->values()->take(10)->toArray();
    }

    private function getRecommendedQuestions(Collection $weakAreas): array
    {
        $questions = collect();

        foreach ($weakAreas as $area) {
            $query = Question::where('approved', true);

            if ($area->analyzed_type === 'topic') {
                $query->where('topic_id', $area->reference_id);
            } elseif ($area->analyzed_type === 'chapter') {
                $query->where('chapter_id', $area->reference_id);
            } elseif ($area->analyzed_type === 'course') {
                $query->where('course_id', $area->reference_id);
            }

            $matching = $query->inRandomOrder()->limit(5)->get(['id', 'topic_id', 'difficulty_level', 'question_type']);
            foreach ($matching as $q) {
                $questions->push([
                    'question_id' => $q->id,
                    'topic' => $q->topic?->topic_name ?? 'General',
                    'difficulty' => $q->difficulty_level ?? 'medium',
                    'reason' => "Practice for: {$area->reference_name}",
                ]);
            }
        }

        return $questions->unique('question_id')->values()->take(15)->toArray();
    }

    private function getRecommendedTopics(Collection $weakAreas): array
    {
        $topics = collect();

        foreach ($weakAreas as $area) {
            $query = Topic::query();

            if ($area->analyzed_type === 'topic') {
                $topic = Topic::withCount('questions')->find($area->reference_id);
                if ($topic) {
                    $topics->push([
                        'topic_id' => $topic->id,
                        'name' => $topic->topic_name,
                        'priority' => 'high',
                        'question_count' => $topic->questions_count,
                    ]);
                }
            } elseif ($area->analyzed_type === 'chapter') {
                $chapterTopics = Topic::where('chapter_id', $area->reference_id)
                    ->withCount('questions')
                    ->get();
                foreach ($chapterTopics as $t) {
                    $topics->push([
                        'topic_id' => $t->id,
                        'name' => $t->topic_name,
                        'priority' => 'high',
                        'question_count' => $t->questions_count,
                    ]);
                }
            } elseif ($area->analyzed_type === 'course') {
                $courseTopics = Topic::where('course_id', $area->reference_id)
                    ->withCount('questions')
                    ->get();
                foreach ($courseTopics as $t) {
                    $topics->push([
                        'topic_id' => $t->id,
                        'name' => $t->topic_name,
                        'priority' => 'medium',
                        'question_count' => $t->questions_count,
                    ]);
                }
            }
        }

        return $topics->unique('topic_id')->values()->take(10)->toArray();
    }

    private function calculateEstimatedMinutes(array $notes, array $questions, array $topics): int
    {
        $noteMinutes = count($notes) * 15;
        $questionMinutes = count($questions) * 5;
        $topicMinutes = count($topics) * 20;

        return min($noteMinutes + $questionMinutes + $topicMinutes, 480);
    }
}
