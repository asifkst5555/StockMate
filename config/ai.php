<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Global StockMate AI Copilot Master Switch
    |--------------------------------------------------------------------------
    */
    'enabled' => (bool) env('AI_COPILOT_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Allow Local / Private Network AI Endpoints (e.g. Ollama / vLLM)
    |--------------------------------------------------------------------------
    | Keep false in multi-tenant production to enforce strict SSRF protection.
    */
    'allow_local_providers' => (bool) env('AI_ALLOW_LOCAL_PROVIDERS', false),

    /*
    |--------------------------------------------------------------------------
    | Allow Stub Provider Fallback When No Real Key Is Configured
    |--------------------------------------------------------------------------
    | Automatically enabled in testing/local when AI_ALLOW_STUB_FALLBACK is unset.
    */
    'allow_stub_fallback' => (bool) env('AI_ALLOW_STUB_FALLBACK', env('APP_ENV') === 'testing'),

    /*
    |--------------------------------------------------------------------------
    | Default Request & Orchestration Guardrails
    |--------------------------------------------------------------------------
    */
    'defaults' => [
        'timeout_seconds' => (int) env('AI_DEFAULT_TIMEOUT', 30),
        'max_retries' => (int) env('AI_DEFAULT_MAX_RETRIES', 1),
        'temperature' => (float) env('AI_DEFAULT_TEMPERATURE', 0.3),
        'max_output_tokens' => (int) env('AI_DEFAULT_MAX_TOKENS', 1200),
        'max_tool_hops' => (int) env('AI_MAX_TOOL_HOPS', 5),
        'max_input_chars' => (int) env('AI_MAX_INPUT_CHARS', 4000),
        'streaming_enabled' => (bool) env('AI_STREAMING_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Circuit Breaker Policy
    |--------------------------------------------------------------------------
    */
    'circuit_breaker' => [
        'failure_threshold' => (int) env('AI_CB_FAILURE_THRESHOLD', 5),
        'failure_window_seconds' => (int) env('AI_CB_WINDOW_SECONDS', 60),
        'open_seconds' => (int) env('AI_CB_OPEN_SECONDS', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Memory, Retention & Action Confirmation
    |--------------------------------------------------------------------------
    */
    'memory' => [
        'recent_message_window' => (int) env('AI_RECENT_WINDOW', 10),
        'summarize_after_messages' => (int) env('AI_SUMMARIZE_AFTER', 16),
        'retention_days' => (int) env('AI_RETENTION_DAYS', 90),
    ],

    'actions' => [
        'confirmation_ttl_minutes' => (int) env('AI_ACTION_TTL_MINUTES', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limits & Voice Guardrails
    |--------------------------------------------------------------------------
    */
    'rate_limits' => [
        'chat_per_minute' => (int) env('AI_CHAT_RATE_LIMIT', 20),
        'voice_per_minute' => (int) env('AI_VOICE_RATE_LIMIT', 15),
    ],

    'voice' => [
        'enabled' => (bool) env('AI_VOICE_ENABLED', true),
        'live_enabled' => (bool) env('AI_LIVE_VOICE_ENABLED', true),
        'max_audio_kb' => (int) env('AI_VOICE_MAX_AUDIO_KB', 10240),
        'max_duration_seconds' => (int) env('AI_VOICE_MAX_SECONDS', 60),
        'max_tts_chars' => (int) env('AI_VOICE_MAX_TTS_CHARS', 1500),
        'max_live_session_seconds' => (int) env('AI_VOICE_MAX_LIVE_SECONDS', 300),
        'max_concurrent_live_sessions' => (int) env('AI_VOICE_MAX_CONCURRENT_SESSIONS', 100),
        'max_tenant_live_sessions' => (int) env('AI_VOICE_MAX_TENANT_SESSIONS', 15),
        'default_voice' => env('AI_VOICE_DEFAULT_VOICE', 'Kore'),
        'default_speed' => (float) env('AI_VOICE_DEFAULT_SPEED', 1.0),
        'supported_languages' => ['en', 'bn'],
        'retention_note' => 'Uploaded audio buffers are processed in-memory/temp files and discarded immediately after transcription; only metadata and transcripts are retained per retention policy.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Supported Feature Routing Keys
    |--------------------------------------------------------------------------
    */
    'feature_keys' => [
        'copilot_chat',
        'analytics_reasoning',
        'report_summary',
        'draft_generation',
        'summarization',
        'voice_stt',
        'voice_tts',
        'voice_live',
    ],

    /*
    |--------------------------------------------------------------------------
    | Deprecated or Unsupported Model Keys (Blocked From Activation / Routing)
    |--------------------------------------------------------------------------
    */
    'deprecated_models' => [
        'gemini-2.5-flash' => 'Deprecated by Google AI Studio (HTTP 404 for new API keys). Use gemini-3.5-flash-lite or gemini-3.1-flash-lite.',
        'gemini-2.0-flash' => 'Legacy Gemini 2.0 model. Prefer gemini-3.5-flash-lite or gemini-3.1-flash-lite.',
        'gemini-1.5-flash' => 'Retired Gemini 1.5 model. Prefer gemini-3.5-flash-lite.',
        'gemini-1.5-pro' => 'Retired Gemini 1.5 model. Prefer gemini-3.5-flash-lite.',
    ],
];
