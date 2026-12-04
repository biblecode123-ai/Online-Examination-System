<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Image Configuration
    |--------------------------------------------------------------------------
    |
    | This file defines the image storage folders for different entity types.
    |
    */

    'folders' => [
        'questions' => 'questions',
        'scholarships' => 'scholarships',
        'ads' => 'ads',
    ],

    'max_size' => env('IMAGE_MAX_SIZE', 5120), // 5MB default

    'allowed_extensions' => [
        'jpg',
        'jpeg',
        'png',
        'gif',
        'webp',
        'svg',
    ],
];
