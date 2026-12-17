<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string|null $email
 * @property string|null $mobile_number
 * @property string $actor_type
 * @property string $status
 */
final class User extends Model
{
    protected $connection = 'identity';

    protected $table = 'identity.users';

    use HasUuids;

    protected $fillable = [
        'mobile_number',
        'mobile_number_normalized',
        'email',
        'status',
        'default_role_id',
        'actor_type',
        'lock_reason',
        'locked_at',
        'lockout_episode_count',
        'failed_attempt_count',
        'last_login_at',
    ];

    protected $casts = [
        'locked_at' => 'immutable_datetime',
        'last_login_at' => 'immutable_datetime',
        'lockout_episode_count' => 'integer',
        'failed_attempt_count' => 'integer',
    ];

    protected $hidden = ['mobile_number_normalized'];

    protected static function booted(): void
    {
        static::created(static function (self $user): void {
            $actorType = strtoupper((string) $user->actor_type);
            $account = match ($actorType) {
                'ADMIN' => AdminUserAccount::class,
                'CUSTOMER' => CustomerUserAccount::class,
                default => null,
            };
            if ($account === null) {
                return;
            }
            $account::query()->firstOrCreate(
                ['identity_user_id' => $user->id],
                [
                    'status' => $actorType === 'ADMIN'
                        ? ($user->status === 'active' ? 'active' : 'suspended')
                        : (string) $user->status,
                    'provisioning_source' => 'identity_auth_flow',
                ],
            );
        });

        static::updated(static function (self $user): void {
            if (! $user->wasChanged('status')) {
                return;
            }
            $account = match (strtoupper((string) $user->actor_type)) {
                'ADMIN' => AdminUserAccount::class,
                'CUSTOMER' => CustomerUserAccount::class,
                default => null,
            };
            if ($account !== null) {
                $accountRecord = $account::query()->where('identity_user_id', $user->id)->first();
                if (strtoupper((string) $user->actor_type) === 'ADMIN') {
                    if ($accountRecord?->provisioning_source === 'legacy_unverified_actor_type'
                        || ($user->status === 'active' && $accountRecord?->status === 'suspended')) {
                        if ($user->status !== 'active') {
                            $accountRecord->update(['status' => 'suspended', 'updated_at' => now()]);
                        }
                        return;
                    }
                } elseif ($accountRecord !== null && in_array($accountRecord->status, ['suspended', 'closed', 'deactivated'], true)
                    && $user->status === 'active') {
                    return;
                }
                if ($accountRecord !== null) {
                    $account::query()->where('identity_user_id', $user->id)->update([
                        'status' => $user->status === 'active' ? 'active' : 'suspended',
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(Credential::class, 'user_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(Session::class, 'user_id');
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class, 'user_id');
    }

    public function otpChallenges(): HasMany
    {
        return $this->hasMany(OtpChallenge::class, 'user_id');
    }
}
