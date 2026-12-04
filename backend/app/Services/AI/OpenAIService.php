<?php

namespace App\Services\AI;

use App\Services\AIImport\AIProviderManager;

class OpenAIService implements AIProviderInterface
{
    private AIProviderManager $aiManager;
    private ?int $userId = null;

    public function __construct()
    {
        $this->aiManager = (new AIProviderManager())
            ->setFeature('content.analysis');
    }

    /**
     * Set the authenticated user ID for request logging.
     */
    public function setUserContext(?int $userId): self
    {
        $this->userId = $userId;
        $this->aiManager->setUserId($userId);
        return $this;
    }

    /**
     * Generate a structured (JSON-parsed) response using the multi-provider failover chain.
     */
    public function generateStructuredResponse(string $systemPrompt, string $userPrompt, array $options = []): array
    {
        return $this->aiManager->generateStructuredResponse($systemPrompt, $userPrompt);
    }

    /**
     * Generate a raw text response using the multi-provider failover chain.
     */
    public function generateText(string $systemPrompt, string $userPrompt, array $options = []): string
    {
        return $this->aiManager->generateText($systemPrompt, $userPrompt);
    }

    /**
     * Get the name of the provider that last succeeded.
     */
    public function getProviderName(): string
    {
        return $this->aiManager->getProviderName();
    }

    /**
     * Check if at least one provider/key is configured.
     */
    public function isConfigured(): bool
    {
        return $this->aiManager->isConfigured();
    }
}
