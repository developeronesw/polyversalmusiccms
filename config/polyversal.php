<?php
return [
    'version' => trim((string)file_get_contents(base_path('VERSION'))),
    'data_path' => env('POLYVERSAL_DATA_PATH', base_path('data')),
    'repository' => 'developeronesw/polyversalmusiccms',
    'release_api' => 'https://api.github.com/repos/developeronesw/polyversalmusiccms/releases/latest',
];
