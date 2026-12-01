<?php

// Clinician AI leaflet generator (experimental). The clinician enters the
// procedures done; an LLM writes the aftercare TEXT, which flows into the
// existing PDF template and SVG set — no images are generated.
return [
    // Master switch; the routes 404 when false.
    'enabled' => (bool) env('CLINICIAN_ENABLED', false),
    'share_days' => (int) env('CLINICIAN_SHARE_DAYS', 30),

    // Which generator to use: 'fake' (deterministic, no network) or 'openai'.
    'provider' => env('CLINICIAN_PROVIDER', 'fake'),

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 30),
    ],

    'custom_visual' => [
        'category' => 'dental',
        'color' => '#2E6FD8',
        'illustration_path' => 'illustrations/dental/tooth-extraction.svg',
    ],

    'dental_shortcuts' => [
        ['key' => 'surgery', 'items' => [
            ['key' => 'tooth_extraction', 'slug' => 'tooth-extraction', 'fields' => ['teeth', 'sutures', 'anaesthesia']],
            ['key' => 'wisdom_tooth_extraction', 'slug' => null, 'fields' => ['teeth', 'sutures', 'anaesthesia']],
            ['key' => 'implant_placement', 'slug' => 'dental-implant', 'fields' => ['teeth', 'location', 'sutures', 'anaesthesia']],
            ['key' => 'bone_graft', 'slug' => null, 'fields' => ['location', 'sutures', 'anaesthesia']],
            ['key' => 'sinus_lift', 'slug' => null, 'fields' => ['location', 'sutures', 'anaesthesia']],
            ['key' => 'apicoectomy', 'slug' => null, 'fields' => ['teeth', 'sutures', 'anaesthesia']],
            ['key' => 'gum_surgery', 'slug' => null, 'fields' => ['teeth', 'location', 'sutures', 'anaesthesia']],
        ]],
        ['key' => 'restorative', 'items' => [
            ['key' => 'filling', 'slug' => null, 'fields' => ['teeth', 'temporary_restoration', 'anaesthesia']],
            ['key' => 'temporary_crown', 'slug' => null, 'fields' => ['teeth', 'anaesthesia']],
            ['key' => 'permanent_crown', 'slug' => null, 'fields' => ['teeth', 'anaesthesia']],
        ]],
        ['key' => 'endo_perio', 'items' => [
            ['key' => 'root_canal', 'slug' => null, 'fields' => ['teeth', 'temporary_restoration', 'anaesthesia']],
            ['key' => 'periodontal_treatment', 'slug' => null, 'fields' => ['teeth', 'location', 'anaesthesia']],
            ['key' => 'scaling_cleaning', 'slug' => null, 'fields' => ['location', 'anaesthesia']],
        ]],
        ['key' => 'prosthetic_other', 'items' => [
            ['key' => 'denture', 'slug' => null, 'fields' => ['location']],
            ['key' => 'orthodontic', 'slug' => null, 'fields' => ['location']],
            ['key' => 'whitening', 'slug' => null, 'fields' => []],
        ]],
    ],

    // Slugs offered as one-tap "fast" buttons (must exist in the seed).
    'common_procedures' => [
        'tooth-extraction', 'wound-suturing', 'minor-burn-dressing', 'vaccination',
        'nosebleed-cauterisation', 'mole-removal', 'iud-insertion', 'cataract-surgery',
    ],
];
