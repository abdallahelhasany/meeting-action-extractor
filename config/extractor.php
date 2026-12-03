<?php

return [
    /*
    | Which TranscriptAnalyzer implementation the container resolves.
    |   local - deterministic rule-based analyzer, no network, no API key (the demo default)
    |   http  - OpenAI-compatible chat completions endpoint, configured below
    */
    'driver' => env('EXTRACTOR_DRIVER', 'local'),

    'http' => [
        'base_url' => env('EXTRACTOR_HTTP_BASE_URL'),
        'api_key' => env('EXTRACTOR_HTTP_API_KEY'),
        'model' => env('EXTRACTOR_HTTP_MODEL'),
        'timeout' => (int) env('EXTRACTOR_HTTP_TIMEOUT', 60),
    ],

    /*
    | ISO weekday (1 = Monday ... 7 = Sunday) of the last working day of the
    | week. "End of the week" and "next week" deadlines resolve to this day.
    | Weeks start on Monday.
    */
    'last_workday' => (int) env('EXTRACTOR_LAST_WORKDAY', 5),

    'max_transcript_kb' => 200,
];
