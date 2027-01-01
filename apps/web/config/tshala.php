<?php

/*
| One installation belongs to one customer. Nothing here is a secret:
| keys for outside services are kept encrypted in the database and are
| managed on the Integrations page.
*/
return [
    'version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: 'dev',
    'build' => env('APP_BUILD', 'local'),
    'customer' => env('TSHALA_CUSTOMER', 'Demo customer'),
    // Search engines stay away until the day of the launch.
    'launched' => (bool) env('TSHALA_LAUNCHED', false),
    'modules_path' => base_path('modules'),
    // Parts made for one customer live here. A core update never touches this folder.
    'extensions_path' => env('TSHALA_EXTENSIONS_PATH', base_path('extensions')),
];
