<?php
return [
    'default' => 'mysql',
    'connections' => ['mysql' => [
        'driver' => 'mysql', 'host' => env('DB_HOST', 'db'), 'port' => env('DB_PORT', 3306),
        'database' => env('DB_DATABASE', 'angela'), 'username' => env('DB_USERNAME', 'angela'),
        'password' => env('DB_PASSWORD', ''), 'prefix' => '', 'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_0900_ai_ci', 'strict' => true, 'timezone' => '-05:00',
    ]],
    'migrations' => ['table' => 'migrations', 'update_date_on_publish' => true],
];
