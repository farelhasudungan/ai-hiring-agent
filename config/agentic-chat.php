<?php

return [
    'demo_user_email' => env('AGENTIC_CHAT_DEMO_USER_EMAIL', 'test@example.com'),

    /*
    |--------------------------------------------------------------------------
    | Browser Stream Timeout
    |--------------------------------------------------------------------------
    |
    | How long the workspace keeps an SSE stream open before it aborts the
    | request and releases the composer. The server-side LLM timeout usually
    | fires first; this is the client-side backstop.
    |
    */
    'stream_timeout_ms' => (int) env('AGENTIC_CHAT_STREAM_TIMEOUT_MS', 120_000),
];
