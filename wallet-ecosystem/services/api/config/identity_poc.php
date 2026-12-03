<?php

declare(strict_types=1);

return [
    // Temporary onboarding PIN used for new customer accounts in the POC.
    'default_temporary_pin' => '111111',

    // Deterministic registration OTP for demos without an SMS/email gateway.
    // It is honored only in local, testing, and staging environments.
    'registration_otp' => (string) env('POC_REGISTRATION_OTP', '999999'),
    'registration_otp_environments' => ['local', 'testing', 'staging'],

    // Deterministic PIN-recovery code is honored only in local/testing/staging.
    'pin_reset_otp' => '999999',
    'pin_reset_otp_environments' => ['local', 'testing', 'staging'],
];
