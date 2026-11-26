<?php

// Clinician AI leaflet generator (experimental). The clinician enters the
// procedures done; an LLM writes the aftercare TEXT, which flows into the
// existing PDF template and SVG set — no images are generated.
return [
    // Master switch; the routes 404 when false.
    'enabled' => (bool) env('CLINICIAN_ENABLED', false),

    // Which generator to use: 'fake' (deterministic, no network) or 'openai'.
    'provider' => env('CLINICIAN_PROVIDER', 'fake'),

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 30),
    ],

    // Slugs offered as one-tap "fast" buttons (must exist in the seed).
    'common_procedures' => [
        'tooth-extraction', 'wound-suturing', 'minor-burn-dressing', 'vaccination',
        'nosebleed-cauterisation', 'mole-removal', 'iud-insertion', 'cataract-surgery',
    ],
];
