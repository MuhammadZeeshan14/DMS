<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Storage quota (dashboard Usage UI)
    |--------------------------------------------------------------------------
    */

    'storage_quota_gb' => (float) env('STORAGE_QUOTA_GB', 10),

    'storage_warn_percent'     => (int) env('STORAGE_WARN_PERCENT', 75),
    'storage_critical_percent' => (int) env('STORAGE_CRITICAL_PERCENT', 90),

    /*
    |--------------------------------------------------------------------------
    | Virus scan
    |--------------------------------------------------------------------------
    |
    | driver:
    |   auto     — ClamAV first, then Windows Defender (Windows only), else missing policy
    |   clamav   — ClamAV only (recommended for Linux production)
    |   defender — Microsoft Defender MpCmdRun only (Windows)
    |   skip     — never scan; mark clean (local demos only — do not use in production)
    |
    | fail_open:
    |   null  — auto: true outside production, false in production
    |   true  — missing scanner / scan errors → mark clean (convenient locally)
    |   false — missing scanner / scan errors → mark "error" (safe for production)
    |
    | require_clean:
    |   When true, download/stream/preview binaries are blocked unless status is clean.
    |   Defaults true in production when unset.
    |
    */
    'virus_scan' => [
        'driver'        => env('VIRUS_SCAN_DRIVER', 'auto'),
        'clamav_path'   => env('CLAMAV_PATH'),
        'defender_path' => env('DEFENDER_MPCMDRUN'),
        'fail_open'     => env('VIRUS_SCAN_FAIL_OPEN') === null
            ? null
            : filter_var(env('VIRUS_SCAN_FAIL_OPEN'), FILTER_VALIDATE_BOOLEAN),
        'require_clean' => env('VIRUS_SCAN_REQUIRE_CLEAN') === null
            ? null
            : filter_var(env('VIRUS_SCAN_REQUIRE_CLEAN'), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    | Self-service registration. Defaults to enabled locally, disabled in production.
    */
    'allow_registration' => env('ALLOW_REGISTRATION') === null
        ? env('APP_ENV') !== 'production'
        : filter_var(env('ALLOW_REGISTRATION'), FILTER_VALIDATE_BOOLEAN),

];
