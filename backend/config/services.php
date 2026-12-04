<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],



    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME', 'ofijandailyquiz_bot'),
        'api_base_url' => env('TELEGRAM_API_BASE_URL', 'https://api.telegram.org'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),

        // Login Widget payload freshness (replay window) in seconds.
        'auth_max_age_seconds' => env('TELEGRAM_AUTH_MAX_AGE_SECONDS', 86400),

        // Daily Quiz: days of sent-question history excluded from selection
        // (recent-duplicate avoidance window).
        'daily_quiz_recent_days' => env('TELEGRAM_DAILY_QUIZ_RECENT_DAYS', 7),

        // Master switch for the scheduled daily-quiz command.
        'daily_questions_enabled' => env('TELEGRAM_DAILY_QUESTIONS_ENABLED', false),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'timeout' => env('OPENAI_TIMEOUT', 60),
    ],

    'short_notes' => [
        'rate_limit_per_minute' => env('SHORT_NOTE_RATE_LIMIT_PER_MINUTE', 30),
    ],

    'premium' => [
        // Department Premium eligibility threshold: a department must have
        // at least this many AVAILABLE (published, usable, assigned)
        // questions before Premium can be sold or used there. The per-
        // department count is always computed from the database — never
        // hardcoded. See PremiumEligibilityService.
        'min_questions' => env('PREMIUM_MIN_QUESTIONS', 400),
    ],

    'exam_access' => [
        // TOTAL number of distinct questions a guest may open across every
        // exam (not per exam). Enforced server-side by ExamAccessService /
        // the `exam.access` middleware — see the Ofijan access rules.
        'guest_question_limit' => env('GUEST_QUESTION_LIMIT', 10),

        // Questions a non-Premium student may open on a Premium exam when
        // their department HAS reached the Premium threshold (questions 1..N
        // free, N+1 onward locked behind the upgrade).
        'premium_preview_limit' => env('PREMIUM_PREVIEW_LIMIT', 10),

        // Anti-rotation: a cookieless (or fabricated-cookie) request is
        // chained to the most recent guest budget from the SAME DEVICE
        // (IP + User-Agent fingerprint) when that budget was active within
        // the last N minutes. Stops cookie rotation from minting fresh
        // 10-question budgets; devices behind a campus NAT keep their own
        // budgets because they hold their own signed cookie / fingerprint.
        'guest_fingerprint_window_minutes' => env('GUEST_FINGERPRINT_WINDOW_MINUTES', 60),

        // Backstop: at most N NEW guest budgets may be created per IP per
        // hour (only cookieless first visits count; signed-cookie holders
        // and chained requests never count). 0 = unlimited.
        'guest_budgets_per_ip_per_hour' => env('GUEST_BUDGETS_PER_IP_PER_HOUR', 30),
    ],
];
