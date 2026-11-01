<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'attachments' => [
            'driver' => 'local',
            'root' => storage_path('app/attachments'),
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ],

        /*
         * Private Relata artwork / proofs (never publicly linked).
         * Dev: local disk under storage/app/tenant-files.
         * Production: set TENANT_FILES_DRIVER=s3 and R2/B2-compatible endpoint env vars.
         */
        'tenant_files' => env('TENANT_FILES_DRIVER', 'local') === 's3'
            ? [
                'driver' => 's3',
                'key' => env('TENANT_FILES_ACCESS_KEY_ID', env('AWS_ACCESS_KEY_ID')),
                'secret' => env('TENANT_FILES_SECRET_ACCESS_KEY', env('AWS_SECRET_ACCESS_KEY')),
                'region' => env('TENANT_FILES_REGION', env('AWS_DEFAULT_REGION', 'auto')),
                'bucket' => env('TENANT_FILES_BUCKET', env('AWS_BUCKET')),
                'url' => env('TENANT_FILES_URL', env('AWS_URL')),
                'endpoint' => env('TENANT_FILES_ENDPOINT', env('AWS_ENDPOINT')),
                'use_path_style_endpoint' => filter_var(
                    env('TENANT_FILES_USE_PATH_STYLE', env('AWS_USE_PATH_STYLE_ENDPOINT', false)),
                    FILTER_VALIDATE_BOOL
                ),
                'visibility' => 'private',
                'throw' => false,
                'report' => false,
            ]
            : [
                'driver' => 'local',
                'root' => storage_path('app/tenant-files'),
                'visibility' => 'private',
                'throw' => false,
                'report' => false,
            ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
