<?php

return [

    'driver' => env('LLM_DRIVER', 'anthropic'),

    'timeout' => (int) env('LLM_TIMEOUT', 120),

    'providers' => [
        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
            'effort' => env('ANTHROPIC_EFFORT', 'medium'),
            'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 16000),
        ],

        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'url' => env('OPENAI_URL', 'https://api.openai.com/v1'),
            'model' => env('OPENAI_MODEL'),
            'max_tokens' => (int) env('OPENAI_MAX_TOKENS', 16000),
        ],

        // Uses Gemini's OpenAI-compatible endpoint. The free tier may use requests to improve Google products.
        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'url' => env('GEMINI_URL', 'https://generativelanguage.googleapis.com/v1beta/openai'),
            'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
            'max_tokens' => env('GEMINI_MAX_TOKENS') === null ? null : (int) env('GEMINI_MAX_TOKENS'),
        ],
    ],

    // Caps the contact history sent to the model, which bounds token usage per request.
    'history' => [
        'logs' => (int) env('LLM_HISTORY_LOGS', 40),
        'events' => (int) env('LLM_HISTORY_EVENTS', 40),
        'opportunities' => (int) env('LLM_HISTORY_OPPORTUNITIES', 30),
        'invoices' => (int) env('LLM_HISTORY_INVOICES', 30),
        'products' => (int) env('LLM_HISTORY_PRODUCTS', 100),
    ],

];
