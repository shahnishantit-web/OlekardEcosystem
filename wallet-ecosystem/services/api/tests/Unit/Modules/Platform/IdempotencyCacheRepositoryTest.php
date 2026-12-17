<?php

declare(strict_types=1);

use App\Modules\Platform\Infrastructure\Cache\IdempotencyCacheRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\Support\UnitTestCase;

uses(UnitTestCase::class);

beforeEach(function (): void {
    Log::spy();
});

test('cache read failure falls back to the database path', function (): void {
    Cache::shouldReceive('store')->once()->with('idempotency')->andThrow(new RuntimeException('Redis unavailable'));

    expect((new IdempotencyCacheRepository)->find('actor', 'key'))->toBeNull();
});

test('cache write failure does not fail a committed operation', function (): void {
    Cache::shouldReceive('store')->once()->with('idempotency')->andThrow(new RuntimeException('Redis unavailable'));

    (new IdempotencyCacheRepository)->store('actor', 'key', ['status' => 200], 60);

    expect(true)->toBeTrue();
});

test('cache delete failure does not fail a committed operation', function (): void {
    Cache::shouldReceive('store')->once()->with('idempotency')->andThrow(new RuntimeException('Redis unavailable'));

    (new IdempotencyCacheRepository)->delete('actor', 'key');

    expect(true)->toBeTrue();
});
