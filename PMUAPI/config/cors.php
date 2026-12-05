<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [...(env('APP_ENV') === 'local' ? ['http://127.0.0.1:3000'] : []), 'http://localhost:3000', 'http://localhost:3001', 'http://localhost:5173', 'http://localhost:8080', 'https://pmuml.onrender.com', 'https://pmuml.onrender.com/*', 'https://pmu-pasacao.com', 'https://pmu-pasacao.com/api/', 'https://pmu-pasacao.com/api/*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => env('CORS_SUPPORTS_CREDENTIALS', false),

];
