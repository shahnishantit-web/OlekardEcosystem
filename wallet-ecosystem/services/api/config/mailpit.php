<?php

declare(strict_types=1);

return [
    'base_url' => rtrim((string) env('MAILPIT_BASE_URL', 'http://127.0.0.1:8025'), '/'),
    'username' => env('MAILPIT_UI_USERNAME'),
    'password' => env('MAILPIT_UI_PASSWORD'),
    'timeout_seconds' => (int) env('MAILPIT_TIMEOUT_SECONDS', 5),
];
