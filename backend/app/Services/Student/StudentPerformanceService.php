<?php

namespace App\Services\Student;

use App\Services\StudentPerformanceService as BaseStudentPerformanceService;

class StudentPerformanceService
{
    protected BaseStudentPerformanceService $performanceService;

    public function __construct(BaseStudentPerformanceService $performanceService)
    {
        $this->performanceService = $performanceService;
    }

    public function getPerformance(int $studentId): array
    {
        $this->performanceService->setStudentId($studentId);
        return $this->performanceService->getPerformance($studentId);
    }

    public function getChallengeQuestions(int $studentId, string $mode = 'weak_topics'): array
    {
        return $this->performanceService->getChallengeQuestions($studentId, $mode);
    }

    public function searchTopicPerformance(int $studentId, string $searchTerm): array
    {
        return $this->performanceService->searchTopicPerformance($studentId, $searchTerm);
    }

    public function getQuestionTypeAnalysis(int $studentId): array
    {
        $data = $this->performanceService->getPerformance($studentId);
        return $data['question_type_analysis'] ?? [];
    }
}
