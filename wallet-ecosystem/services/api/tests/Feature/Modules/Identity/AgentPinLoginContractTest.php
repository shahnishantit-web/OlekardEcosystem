<?php

declare(strict_types=1);

use Tests\TestCase;

uses(TestCase::class);

function agentPinContractTestPhone(): string
{
    return '+267' . str_pad((string) random_int(0, 99_999_999), 8, '0', STR_PAD_LEFT);
}

it('rejects a client-generated hash instead of treating it as a PIN', function (): void {
    $response = $this->postJson('/v1/agent/auth/login', [
        'phone' => agentPinContractTestPhone(),
        'pin' => password_hash('123456', PASSWORD_BCRYPT),
    ]);

    $response->assertUnprocessable();
});

it('passes numeric PIN input to Identity verification', function (): void {
    $response = $this->postJson('/v1/agent/auth/login', [
        'phone' => agentPinContractTestPhone(),
        'pin' => '123456',
    ]);

    // The fixture account does not exist in this test. 401 proves the value
    // passed request validation and reached the authoritative Identity lookup.
    $response->assertUnauthorized();
});
