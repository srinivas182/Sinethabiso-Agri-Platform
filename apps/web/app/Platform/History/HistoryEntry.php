<?php

namespace App\Platform\History;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property Carbon $happened_at
 * @property string $actor_name
 * @property string $action
 * @property string $subject_type
 * @property string $subject_id
 * @property string $subject_name
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string|null $reason
 * @property string|null $ip_address
 */
class HistoryEntry extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.vO';

    protected function casts(): array
    {
        return ['happened_at' => 'datetime', 'before' => 'array', 'after' => 'array'];
    }
}
