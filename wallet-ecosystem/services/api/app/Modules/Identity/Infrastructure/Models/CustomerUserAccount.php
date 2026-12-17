<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CustomerUserAccount extends Model
{
    use HasUuids;

    protected $connection = 'identity';
    protected $table = 'identity.customer_users';
    protected $fillable = ['identity_user_id', 'status', 'provisioning_source', 'provisioned_by_identity_user_id'];

    public function identity(): BelongsTo
    {
        return $this->belongsTo(User::class, 'identity_user_id');
    }
}
