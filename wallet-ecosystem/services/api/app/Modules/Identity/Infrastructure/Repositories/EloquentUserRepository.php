<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Repositories;

use App\Modules\Identity\Domain\Contracts\UserRepositoryInterface;
use App\Modules\Identity\Domain\Exceptions\IdentityContactUpdateException;
use App\Modules\Identity\Application\Services\PhoneNumberNormalizer;
use App\Modules\Identity\Infrastructure\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class EloquentUserRepository implements UserRepositoryInterface
{
    public function __construct(private readonly PhoneNumberNormalizer $phoneNumbers) {}

    public function findByMobile(string $mobileNumber): ?User
    {
        return User::where(static function ($query) use ($mobileNumber): void {
            $query->where('mobile_number', $mobileNumber)
                ->orWhere('mobile_number_normalized', $mobileNumber);
        })->first();
    }

    public function findByEmail(string $email): ?User
    {
        return User::where('email', mb_strtolower($email))->first();
    }

    public function findById(string $id): ?User
    {
        return User::find($id);
    }

    public function create(array $attributes): User
    {
        if (isset($attributes['mobile_number']) && $attributes['mobile_number'] !== null) {
            $attributes['mobile_number'] = $this->phoneNumbers->normalize((string) $attributes['mobile_number']);
            $attributes['mobile_number_normalized'] = $attributes['mobile_number'];
        }
        return DB::connection('identity')->transaction(static fn (): User => User::create($attributes));
    }

    public function updateStatus(string $id, string $status, array $extra = []): void
    {
        DB::connection('identity')->transaction(static function () use ($id, $status, $extra): void {
            $user = User::where('id', $id)->lockForUpdate()->first();
            if ($user === null) {
                return;
            }
            $user->fill(array_merge(['status' => $status], $extra));
            $user->save();
        });
    }

    public function incrementFailedAttempts(string $id): void
    {
        User::where('id', $id)->increment('failed_attempt_count');
    }

    public function resetFailedAttempts(string $id): void
    {
        User::where('id', $id)->update(['failed_attempt_count' => 0]);
    }

    public function incrementLockoutEpisode(string $id): void
    {
        User::where('id', $id)->increment('lockout_episode_count');
    }

    public function updateLockedAt(string $id, \DateTimeInterface $lockedAt): void
    {
        User::where('id', $id)->update(['locked_at' => $lockedAt->format('Y-m-d H:i:s')]);
    }

    public function updateLastLogin(string $id): void
    {
        User::where('id', $id)->update([
            'last_login_at'      => now(),
            'locked_at'          => null,
            'failed_attempt_count' => 0,
        ]);
    }

    public function updateContactInfo(string $userId, ?string $email, ?string $mobile): void
    {
        $fields = [];

        if ($email !== null) {
            $fields['email'] = mb_strtolower($email);
        }

        if ($mobile !== null) {
            $fields['mobile_number'] = $this->phoneNumbers->normalize($mobile);
            $fields['mobile_number_normalized'] = $fields['mobile_number'];
            if (DB::connection('identity')->table('identity.mobile_number_conflicts')
                ->where('normalized_number', $fields['mobile_number'])->exists()) {
                throw new IdentityContactUpdateException('Contact update failed: the supplied mobile number requires identity conflict review.');
            }
        }

        if ($fields === []) {
            return;
        }

        try {
            $affected = User::where('id', $userId)->update($fields);
        } catch (UniqueConstraintViolationException $e) {
            throw new IdentityContactUpdateException(
                'Contact update failed: the supplied email or mobile number is already in use.',
                previous: $e,
            );
        }

        if ($affected === 0) {
            throw new IdentityContactUpdateException(
                "User [{$userId}] not found; contact info was not updated.",
            );
        }
    }
}
