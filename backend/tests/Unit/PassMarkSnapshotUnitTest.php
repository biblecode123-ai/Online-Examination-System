<?php

namespace Tests\Unit;

use App\Models\ExamAttempt;
use App\Models\Exam;
use Tests\TestCase;

class PassMarkSnapshotUnitTest extends TestCase
{
    public function test_effective_pass_mark_and_passed_with_snapshot(): void
    {
        $attempt = new ExamAttempt([
            'score' => 75.00,
            'pass_mark' => 70,
            'passed' => true,
        ]);

        $this->assertEquals(70.0, $attempt->getEffectivePassMark());
        $this->assertTrue($attempt->getEffectivePassed());
    }

    public function test_effective_pass_mark_and_passed_with_fallback(): void
    {
        $exam = new Exam([
            'passing_percentage' => 60,
        ]);

        $attempt = new ExamAttempt([
            'score' => 50.00,
            'pass_mark' => null,
            'passed' => null,
        ]);
        $attempt->setRelation('exam', $exam);

        $this->assertEquals(60.0, $attempt->getEffectivePassMark());
        $this->assertFalse($attempt->getEffectivePassed());

        // Score 65 >= 60 -> true
        $attempt2 = new ExamAttempt([
            'score' => 65.00,
            'pass_mark' => null,
            'passed' => null,
        ]);
        $attempt2->setRelation('exam', $exam);
        $this->assertTrue($attempt2->getEffectivePassed());
    }
}
