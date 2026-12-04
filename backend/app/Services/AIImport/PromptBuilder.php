<?php

namespace App\Services\AIImport;

class PromptBuilder
{
    private array $context = [];

    public function setContext(string $key, mixed $value): self
    {
        $this->context[$key] = $value;
        return $this;
    }

    public function buildExtractionPrompt(string $chunkText): array
    {
        $system = $this->buildSystemPrompt('extraction');
        $user = $this->buildUserPrompt('extraction', $chunkText);

        return ['system' => $system, 'user' => $user];
    }

    public function buildGenerationPrompt(string $chunkText): array
    {
        $system = $this->buildSystemPrompt('generation');
        $user = $this->buildUserPrompt('generation', $chunkText);

        return ['system' => $system, 'user' => $user];
    }

    private function buildSystemPrompt(string $mode): string
    {
        $language = $this->context['language'] ?? 'English';
        $questionType = $this->context['question_type'] ?? 'multiple_choice';
        $difficulty = $this->context['difficulty'] ?? 'medium';
        $bloomLevel = $this->context['bloom_level'] ?? 'auto';
        $department = $this->context['department'] ?? '';
        $course = $this->context['course'] ?? '';
        $chapter = $this->context['chapter'] ?? '';
        $topic = $this->context['topic'] ?? '';

        $prompt = "You are an expert educational content analyst and question writer.\n";
        $prompt .= "Your task is to {$mode} questions from the provided text.\n\n";
        $prompt .= "RULES:\n";
        $prompt .= "- Return ONLY valid JSON, no markdown, no explanation.\n";
        $prompt .= "- All questions must be in {$language}.\n";
        $prompt .= "- Default question type: {$questionType}\n";
        $prompt .= "- Default difficulty: {$difficulty}\n";

        if ($bloomLevel !== 'auto') {
            $prompt .= "- Target Bloom's taxonomy level: {$bloomLevel}\n";
        }

        if ($department) $prompt .= "- Department: {$department}\n";
        if ($course) $prompt .= "- Course: {$course}\n";
        if ($chapter) $prompt .= "- Chapter: {$chapter}\n";
        if ($topic) $prompt .= "- Topic: {$topic}\n";

        $prompt .= "\nJSON FORMAT:\n";
        $prompt .= '{';
        $prompt .= '"questions": [{';
        $prompt .= '"question": "string",';
        $prompt .= '"question_type": "multiple_choice|true_false|essay|blank|matching",';
        $prompt .= '"options": [{"label": "A", "text": "string", "is_correct": false}],';
        $prompt .= '"correct_answer": "string",';
        $prompt .= '"difficulty": "easy|medium|hard",';
        $prompt .= '"bloom_level": "remember|understand|apply|analyze|evaluate|create",';
        $prompt .= '"chapter": "string",';
        $prompt .= '"topic": "string",';
        $prompt .= '"marks": 1,';
        $prompt .= '"estimated_time": 60,';
        $prompt .= '"explanation": "string",';
        $prompt .= '"reference": "string",';
        $prompt .= '"tags": ["string"]';
        $prompt .= '}]';
        $prompt .= '}\n';

        $prompt .= "\nFor multiple_choice: provide exactly 4 options with one correct.\n";
        $prompt .= "For true_false: provide exactly 2 options (True/False).\n";
        $prompt .= "For essay: leave options empty, put model answer in correct_answer.\n";
        $prompt .= "For blank: provide the fill-in answer in correct_answer.\n";

        if ($mode === 'extraction') {
            $prompt .= "\nEXTRACTION MODE: The text contains existing exam questions. Extract them accurately. Preserve the original wording as much as possible.\n";
        } else {
            $prompt .= "\nGENERATION MODE: The text is study material (notes, textbook, etc.). Generate NEW questions based on the content. Make questions clear, unambiguous, and educationally valuable.\n";
        }

        return $prompt;
    }

    private function buildUserPrompt(string $mode, string $chunkText): string
    {
        $sanitized = $this->sanitizeForPrompt($chunkText);
        return "Here is the document content to process:\n\n{$sanitized}";
    }

    private function sanitizeForPrompt(string $text): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        $text = mb_substr($text, 0, 12000, 'UTF-8');
        return $text;
    }
}
