<?php

return [
    'base_url' => env('BOOSTIFY237_BASE_URL', 'https://boostify237.com'),
    'endpoint' => env('BOOSTIFY237_ENDPOINT', '/api/v2'),
    'api_key' => env('BOOSTIFY237_API_KEY'),
    'timeout' => (int) env('BOOSTIFY237_TIMEOUT', 30),
    'xaf_per_rate_unit' => (float) env('BOOSTIFY237_XAF_PER_RATE_UNIT', 1),
];
