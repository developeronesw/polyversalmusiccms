<?php
return [
    'version' => trim((string)file_get_contents(base_path('VERSION'))),
    'data_path' => env('POLYVERSAL_DATA_PATH', base_path('data')),
    // Media backend selection is private deployment configuration, not user input.
    'media_driver' => env('POLYVERSAL_MEDIA_DRIVER','local'),
    'media_s3' => [
        'driver'=>'s3',
        'key'=>env('POLYVERSAL_S3_KEY'),
        'secret'=>env('POLYVERSAL_S3_SECRET'),
        'region'=>env('POLYVERSAL_S3_REGION','us-east-1'),
        'bucket'=>env('POLYVERSAL_S3_BUCKET'),
        'endpoint'=>env('POLYVERSAL_S3_ENDPOINT'),
        'use_path_style_endpoint'=>env('POLYVERSAL_S3_PATH_STYLE',false),
        'root'=>env('POLYVERSAL_S3_PREFIX','polyversal-media'),
        'visibility'=>'private',
        'throw'=>true,
    ],
    'legal_scan_required'=>(bool)env('POLYVERSAL_LEGAL_SCAN_REQUIRED',false),
    'label_alpha'=>(bool)env('POLYVERSAL_LABEL_ALPHA',false),
    'commerce_test'=>(bool)env('POLYVERSAL_COMMERCE_TEST',false),
    'stripe_test_key'=>env('POLYVERSAL_STRIPE_TEST_KEY'),
    'stripe_webhook_secret'=>env('POLYVERSAL_STRIPE_WEBHOOK_SECRET'),
    'managed_updates' => (bool)env('POLYVERSAL_MANAGED_UPDATES',false),
    'repository' => 'developeronesw/polyversalmusiccms',
    'release_api' => 'https://api.github.com/repos/developeronesw/polyversalmusiccms/releases/latest',
];
