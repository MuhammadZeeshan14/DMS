<?php

return [

    'enabled' => env('AI_ENABLED', true),

    /*
    | Supported: mock, openai
    | Swap provider here without changing application services.
    */
    'provider' => env('AI_PROVIDER', 'mock'),

    'queue' => env('AI_QUEUE', 'ai'),

    'skip_confidential' => env('AI_SKIP_CONFIDENTIAL', true),

    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model'   => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'base_url'=> env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
    ],

    'summarization' => [
        'min_text_length' => 50,
        'max_input_chars' => 12000,
    ],

    'chunking' => [
        'size'     => 1000,
        'overlap'  => 100,
    ],

];
