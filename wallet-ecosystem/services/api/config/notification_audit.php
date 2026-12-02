<?php

declare(strict_types=1);

return [
    // Demo message previews contain live authentication codes. Keep this enabled
    // only in local, testing, or isolated staging POC environments.
    'poc_auth_message_preview_enabled' => (bool) env(
        'NOTIFICATION_POC_AUTH_MESSAGE_PREVIEW',
        env('APP_ENV', 'production') === 'local',
    ),
    'poc_auth_message_preview_ttl_seconds' => (int) env(
        'NOTIFICATION_POC_AUTH_MESSAGE_PREVIEW_TTL_SECONDS',
        300,
    ),
];
