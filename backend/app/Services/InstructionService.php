<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\Question;
use App\Models\Instruction;
use Illuminate\Support\Collection;

class InstructionService
{
    /**
     * Get all merged instructions for a specific question within a context.
     *
     * @param Question $question
     * @param Exam|null $exam
     * @return Collection
     */
    public function getMergedInstructions(Question $question, Exam $exam = null): Collection
    {
        $instructions = collect();

        // 1. Global Instructions
        $instructions = $instructions->merge(
            Instruction::where('type', 'global')->where('is_active', true)->orderBy('order_index')->get()
        );

        // 2. Exam Instructions
        if ($exam) {
            $instructions = $instructions->merge(
                $exam->instructions()->where('is_active', true)->orderBy('order_index')->get()
            );
        }

        // 3. Passage Instructions
        if ($question->passage) {
            $instructions = $instructions->merge(
                $question->passage->instructions()->where('is_active', true)->orderBy('order_index')->get()
            );
        }

        // 4. Group Instructions
        if ($question->group) {
            $instructions = $instructions->merge(
                $question->group->instructions()->where('is_active', true)->orderBy('order_index')->get()
            );
        }

        // 5. Question Instructions
        $instructions = $instructions->merge(
            $question->instructions()->where('is_active', true)->orderBy('order_index')->get()
        );

        return $instructions->map(function ($instruction) {
            return [
                'id' => $instruction->id,
                'content' => $instruction->content,
                'type' => $instruction->type,
                'order_index' => $instruction->order_index,
            ];
        });
    }

    /**
     * Get instructions for an entire exam, grouped by relevance.
     * This can be used for pre-fetching instructions.
     */
    public function getExamInstructions(Exam $exam): array
    {
        $global = Instruction::where('type', 'global')->where('is_active', true)->orderBy('order_index')->get();
        $examInstructions = $exam->instructions()->where('is_active', true)->orderBy('order_index')->get();
        
        return [
            'global' => $global,
            'exam' => $examInstructions,
        ];
    }
}
