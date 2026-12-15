<?php
return [
    'driver' => 'database', 'table' => 'sessions', 'lifetime' => 120, 'expire_on_close' => false,
    'encrypt' => true, 'files' => storage_path('framework/sessions'), 'connection' => null, 'store' => null,
    'lottery' => [2, 100], 'cookie' => 'angela_session', 'path' => '/', 'domain' => null,
    'secure' => (bool) env('SESSION_SECURE_COOKIE', false), 'http_only' => true, 'same_site' => 'lax',
];
