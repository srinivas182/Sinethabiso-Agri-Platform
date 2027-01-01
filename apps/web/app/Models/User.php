<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property string $email
 * @property bool $is_owner
 * @property string $language
 * @property Carbon|null $last_sign_in_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids;

    /** is_owner is left out on purpose: it is only set on the server. */
    protected $fillable = ['name', 'email', 'password', 'language'];

    protected $attributes = ['language' => 'en', 'is_owner' => false];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_owner' => 'boolean', 'last_sign_in_at' => 'datetime'];
    }
}
