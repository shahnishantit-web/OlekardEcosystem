<?php

declare(strict_types=1);

$routeJson = (string) env('MAILPIT_SMS_ROUTES', '{}');
$routeFile = env('MAILPIT_SMS_ROUTES_FILE');
if (is_string($routeFile) && $routeFile !== '' && is_readable($routeFile)) {
    $contents = file_get_contents($routeFile);
    if (is_string($contents)) {
        $routeJson = $contents;
    }
}
$routes = json_decode($routeJson, true);

return [
    'enabled' => filter_var(env('MAILPIT_SMS_ENABLED', false), FILTER_VALIDATE_BOOL),
    'allowed_environments' => ['local', 'testing', 'staging'],
    'routes' => is_array($routes) ? $routes : [],
    'sender' => env('MAILPIT_SMS_FROM', 'OleKard POC <poc-sms@olekard.local>'),
    'subject' => env('MAILPIT_SMS_SUBJECT', 'POC SMS · Verification code'),
    'timeout_seconds' => max(1, (int) env('MAILPIT_SMS_TIMEOUT_SECONDS', 5)),
];
