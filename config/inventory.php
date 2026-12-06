<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Asynchronous Product Import Queue Feature Flag
    |--------------------------------------------------------------------------
    |
    | When enabled, product imports are queued and processed asynchronously.
    | When false (default), the legacy synchronous import is preserved.
    |
    */
    'queue_import_enabled' => filter_var(env('QUEUE_IMPORT_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Product Import Maximum Upload Size (Kilobytes)
    |--------------------------------------------------------------------------
    |
    | Maximum allowed file size for product import uploads in kilobytes.
    | Default is 20480 KB (20 MB).
    |
    */
    'max_upload_size_kb' => (int) env('PRODUCT_IMPORT_MAX_SIZE_KB', 20480),

    /*
    |--------------------------------------------------------------------------
    | Chunk Size
    |--------------------------------------------------------------------------
    |
    | Number of product rows processed per database chunk.
    |
    */
    'chunk_size' => (int) env('PRODUCT_IMPORT_CHUNK_SIZE', 100),

    /*
    |--------------------------------------------------------------------------
    | Product Import Job Timeout (Seconds)
    |--------------------------------------------------------------------------
    |
    | Maximum execution time for the asynchronous product import job.
    | Must always be strictly shorter than queue connection retry_after
    | to avoid duplicate worker execution.
    |
    */
    'job_timeout' => (int) env('PRODUCT_IMPORT_JOB_TIMEOUT', 180),
];
