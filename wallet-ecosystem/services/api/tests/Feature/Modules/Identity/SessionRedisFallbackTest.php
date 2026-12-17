<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Identity;

use App\Modules\Identity\Domain\Exceptions\InvalidCredentialsException;
use App\Modules\Identity\Domain\Services\SessionService;
use Ramsey\Uuid\Uuid;
use Tests\Support\IdentityTestCase;
use Tests\Support\UnavailableRedisConnection;

final class SessionRedisFallbackTest extends IdentityTestCase
{
    public function test_active_database_session_remains_valid_when_redis_is_unavailable(): void
    {
        $sessionId = $this->createSession('active');
        $this->replaceIdentityRedis(new UnavailableRedisConnection);

        $session = app(SessionService::class)->validateSession($sessionId);

        $this->assertSame($sessionId, $session->id);
    }

    public function test_database_revocation_is_enforced_when_redis_is_unavailable(): void
    {
        $sessionId = $this->createSession('revoked');
        $this->replaceIdentityRedis(new UnavailableRedisConnection);

        $this->expectException(InvalidCredentialsException::class);
        app(SessionService::class)->validateSession($sessionId);
    }

    private function createSession(string $status): string
    {
        $userId = (string) Uuid::uuid7();
        $sessionId = (string) Uuid::uuid7();
        $roleId = \DB::connection('identity')->table('identity.roles')->where('slug', 'admin')->value('id');
        \DB::connection('identity')->table('identity.users')->insert([
            'id' => $userId,
            'email' => $sessionId.'@session-test.local',
            'status' => 'active',
            'actor_type' => 'ADMIN',
            'default_role_id' => $roleId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \DB::connection('identity')->table('identity.sessions')->insert([
            'id' => $sessionId,
            'user_id' => $userId,
            'refresh_token_hash' => hash('sha256', $sessionId),
            'refresh_token_family_id' => (string) Uuid::uuid7(),
            'status' => $status,
            'actor_type' => 'ADMIN',
            'last_activity_at' => now(),
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $sessionId;
    }

    private function replaceIdentityRedis(object $connection): void
    {
        $manager = $this->app->make('redis');
        $reflection = new \ReflectionProperty($manager, 'connections');
        $connections = $reflection->getValue($manager);
        $connections['identity'] = $connection;
        $reflection->setValue($manager, $connections);
    }
}
