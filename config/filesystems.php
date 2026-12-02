<?php

$r2Endpoint = env('AWS_ENDPOINT', env('AWS_ENDPOINT_URL'));

/*
|--------------------------------------------------------------------------
| S3 / Cloudflare R2 disk options
|--------------------------------------------------------------------------
|
| R2 rejects per-object ACLs and recent aws-sdk-php checksum headers.
| Laravel also auto-disables retain_visibility when the endpoint host
| contains r2.cloudflarestorage.com; we set it explicitly anyway.
|
*/
$s3Disk = [
    'driver' => 's3',
    'key' => env('AWS_ACCESS_KEY_ID'),
    'secret' => env('AWS_SECRET_ACCESS_KEY'),
    'region' => env('AWS_DEFAULT_REGION', 'auto'),
    'bucket' => env('AWS_BUCKET'),
    'url' => env('AWS_URL'),
    'endpoint' => $r2Endpoint,
    'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
    'throw' => false,
    'report' => false,
    'retain_visibility' => false,
    'request_checksum_calculation' => 'when_required',
    'response_checksum_validation' => 'when_required',
];

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        /*
        | Portfolio uploads use this disk (see ProjectController).
        | - Local / Herd: filesystem under storage/app/public (+ storage:link)
        | - Laravel Cloud R2: set AWS_BUCKET (+ key/secret/endpoint/url). When
        |   AWS_BUCKET is present, this disk switches to the S3 driver.
        | Do not set Flysystem "visibility" on the S3/R2 variant — R2 ACLs 501.
        */
        'public' => env('AWS_BUCKET')
            ? $s3Disk
            : [
                'driver' => 'local',
                'root' => storage_path('app/public'),
                'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
                'visibility' => 'public',
                'throw' => false,
                'report' => false,
            ],

        's3' => $s3Disk,

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
