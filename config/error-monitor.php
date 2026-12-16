<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    | When true, the package auto-registers a reportable() callback on the
    | app's exception handler so every unhandled exception is captured
    | without the host app touching bootstrap/app.php.
    */
    'enabled' => env('ERROR_MONITOR_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | AI Analysis
    |--------------------------------------------------------------------------
    | When true, a new/repeat-eligible error is sent to the bound
    | ErrorAnalyzer before the notification email is built.
    */
    'ai_analysis_enabled' => env('ERROR_MONITOR_AI_ANALYSIS_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    | The Eloquent model used to store captured errors. Override this in your
    | app's published config to point to your own model, which should extend
    | \HeritageApps\ErrorMonitor\Models\SystemError and add whichever
    | landlord-connection trait your app uses (e.g. UsesLandlordConnection).
    | Leave pointing at the package model if your app's default database
    | connection already is the landlord connection.
    */
    'models' => [
        'system_error' => \HeritageApps\ErrorMonitor\Models\SystemError::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Notification Recipients & Throttling
    |--------------------------------------------------------------------------
    | Used by the default ConfigErrorMonitorSettings implementation. Bind your
    | own \HeritageApps\ErrorMonitor\Contracts\ErrorMonitorSettings in your
    | app's service provider if recipients/threshold need to be editable at
    | runtime (e.g. from a landlord settings screen).
    */
    'recipients' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ERROR_MONITOR_RECIPIENTS', ''))
    ))),

    'repeat_threshold_minutes' => (int) env('ERROR_MONITOR_REPEAT_THRESHOLD_MINUTES', 60),

    /*
    |--------------------------------------------------------------------------
    | OpenAI Configuration
    |--------------------------------------------------------------------------
    | Used by the default OpenAiFaultAnalyzer implementation. Bind your own
    | \HeritageApps\ErrorMonitor\Contracts\ErrorAnalyzer if your app needs to
    | route the call through its own cost-tracked AI client.
    */
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('ERROR_MONITOR_OPENAI_MODEL', 'gpt-6-luna'),
        // Reasoning models only (GPT-5, GPT-6, o-series): none, low, medium, high.
        'reasoning_effort' => env('ERROR_MONITOR_OPENAI_REASONING_EFFORT', 'none'),
        'timeout' => (int) env('ERROR_MONITOR_OPENAI_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Probe Detection
    |--------------------------------------------------------------------------
    | Annotates an alert with "possible automated probe" when an allowlisted
    | exception arrives as an unauthenticated burst. It never suppresses,
    | delays or re-routes an alert: the email is sent and recorded exactly as
    | normal. Keep the allowlist narrow - only exception types that a crafted
    | request can trigger but ordinary use of a working page cannot.
    */
    'probe_detection' => [
        'enabled' => env('ERROR_MONITOR_PROBE_DETECTION_ENABLED', true),

        'exceptions' => [
            \Livewire\Features\SupportFileUploads\MissingFileUploadsTraitException::class,
        ],

        'min_occurrences' => 3,

        'window_seconds' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Transient Faults
    |--------------------------------------------------------------------------
    | Database exceptions whose message contains one of these phrases are still
    | recorded but do not send an alert email. Use only exact server messages
    | for short, self-healing states. The first covers Postgres restarting
    | after an unattended upgrade. Never add a generic phrase such as
    | "connection refused", which would also hide a real outage.
    */
    'transient_faults' => [
        'enabled' => env('ERROR_MONITOR_TRANSIENT_FAULTS_ENABLED', true),

        'phrases' => [
            'the database system is starting up',
        ],

        // Occurrences closer together than this belong to one episode.
        'episode_gap_seconds' => 120,

        // An episode that lasts this long is no longer treated as self-healing
        // and alerts as normal.
        'persist_minutes' => 10,
    ],

];
