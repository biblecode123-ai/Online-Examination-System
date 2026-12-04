<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Entrance Exam Stream Subjects
    |--------------------------------------------------------------------------
    |
    | Define which subjects (courses) each entrance exam stream covers.
    | Course names must match the `name` column in the `courses` table.
    | To add a new stream or change subjects, simply update this file.
    |
    */

    'streams' => [
        'Natural Science' => [
            'Mathematics',
            'Physics',
            'Chemistry',
            'Biology',
            'English',
            'Aptitude',
            'Civics',
        ],

        'Social Science' => [
            'Mathematics',
            'English',
            'Aptitude',
            'Civics',
            'Economics',
            'Geography',
            'History',
        ],
    ],
];
