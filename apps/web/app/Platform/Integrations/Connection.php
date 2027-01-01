<?php

namespace App\Platform\Integrations;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $provider
 * @property array<string, string> $credentials
 * @property string $status
 * @property string|null $message
 * @property Carbon|null $tested_at
 */
class Connection extends Model
{
    use HasUuids;

    protected $table = 'integration_connections';

    protected $fillable = ['provider', 'credentials', 'status', 'message', 'tested_at'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'tested_at' => 'datetime'];
    }
}
