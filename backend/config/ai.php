<?php

return [
    /*
    |--------------------------------------------------------------------------
    | AI Management Configuration
    |--------------------------------------------------------------------------
    |
    | This config drives the enterprise AI management platform.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Default Settings
    |--------------------------------------------------------------------------
    */
    'defaults' => [
        'temperature' => 0.7,
        'max_tokens' => 2048,
        'top_p' => 1.0,
        'timeout' => 60,
        'retry_attempts' => 3,
        'cache_enabled' => false,
        'cache_minutes' => 60,
        'health_check_interval' => 5, // minutes
    ],

    /*
    |--------------------------------------------------------------------------
    | Feature Routes
    |--------------------------------------------------------------------------
    |
    | Pre-configured features that will be created during seed.
    | Admin can override these in the AI Settings UI.
    |
    */
    'features' => [
        'question_analysis' => [
            'description' => 'Analyze questions for content gaps and quality',
            'temperature' => 0.3,
            'max_tokens' => 2048,
        ],
        'explanation' => [
            'description' => 'Generate educational explanations for questions',
            'temperature' => 0.7,
            'max_tokens' => 2048,
        ],
        'import' => [
            'description' => 'Extract and generate questions from documents',
            'temperature' => 0.3,
            'max_tokens' => 4000,
        ],
        'content_generation' => [
            'description' => 'Generate educational content and summaries',
            'temperature' => 0.7,
            'max_tokens' => 4096,
        ],
        'categorization' => [
            'description' => 'Categorize questions by domain and bloom level',
            'temperature' => 0.2,
            'max_tokens' => 1024,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cost Rates (per token in USD)
    |--------------------------------------------------------------------------
    |
    | Used for estimating AI usage costs. These are approximate rates.
    | Adjust based on your actual provider pricing.
    |
    */
    'cost_rates' => [
        'openai' => ['input' => 0.0000025, 'output' => 0.00001],
        'gemini' => ['input' => 0.0000005, 'output' => 0.0000015],
        'groq' => ['input' => 0.0000007, 'output' => 0.000002],
        'openrouter' => ['input' => 0.000002, 'output' => 0.000008],
        'deepseek' => ['input' => 0.0000015, 'output' => 0.000005],
        'mistral' => ['input' => 0.000001, 'output' => 0.000004],
        'together' => ['input' => 0.000001, 'output' => 0.000004],
        'nvidia' => ['input' => 0.0000005, 'output' => 0.000002],
        'huggingface' => ['input' => 0.0000005, 'output' => 0.000002],
        'cohere' => ['input' => 0.000001, 'output' => 0.000004],
        'cerebras' => ['input' => 0.0000005, 'output' => 0.000002],
        'cloudflare' => ['input' => 0.0000003, 'output' => 0.000001],
    ],
];
