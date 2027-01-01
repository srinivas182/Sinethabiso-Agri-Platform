<?php

namespace App\Models;

use App\Platform\People\Assignment;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $password
 * @property Carbon|null $blocked_at
 * @property string|null $blocked_reason
 * @property string|null $second_step_secret
 * @property Carbon|null $second_step_at
 * @property list<string>|null $second_step_spare
 * @property Carbon|null $signed_out_at
 * @property Carbon|null $invite_until
 * @property bool $is_owner
 * @property bool $is_staff
 * @property string $language
 * @property Carbon|null $last_sign_in_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids;

    /** is_owner is left out on purpose: it is only set on the server. */
    protected $fillable = ['name', 'email', 'phone', 'password', 'language'];

    protected $attributes = [
        'language' => 'en', 'is_owner' => false, 'is_staff' => true, 'email' => null, 'phone' => null, 'password' => null,
        'blocked_at' => null, 'blocked_reason' => null, 'second_step_secret' => null, 'second_step_at' => null,
        'second_step_spare' => null, 'signed_out_at' => null, 'invite_hash' => null, 'invite_until' => null,
    ];

    protected $hidden = ['password', 'remember_token', 'second_step_secret', 'second_step_spare', 'invite_hash'];

    /** @return HasMany<Assignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed', 'is_owner' => 'boolean', 'is_staff' => 'boolean', 'last_sign_in_at' => 'datetime', 'blocked_at' => 'datetime',
            'second_step_secret' => 'encrypted', 'second_step_at' => 'datetime', 'second_step_spare' => 'encrypted:array',
            'signed_out_at' => 'datetime', 'invite_until' => 'datetime',
        ];
    }
}
