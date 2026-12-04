<?php

namespace App\Services\AI;

interface AIProviderInterface
{
    public function generateStructuredResponse(string $systemPrompt, string $userPrompt, array $options = []): array;

    public function generateText(string $systemPrompt, string $userPrompt, array $options = []): string;

    public function getProviderName(): string;
}
