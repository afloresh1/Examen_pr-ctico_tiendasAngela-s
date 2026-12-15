<?php
return [
    'name' => 'Angela', 'env' => env('APP_ENV', 'production'), 'debug' => (bool) env('APP_DEBUG', false),
    'url' => env('APP_URL', 'http://localhost:8080'), 'timezone' => 'America/Lima',
    'locale' => 'es', 'fallback_locale' => 'es', 'faker_locale' => 'es_PE',
    'cipher' => 'AES-256-CBC', 'key' => env('APP_KEY'),
    'previous_keys' => [], 'maintenance' => ['driver' => 'file'],
];
