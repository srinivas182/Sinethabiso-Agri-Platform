<?php

namespace Modules\Approvals;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody wants other rules for who says yes, and another person agrees.
 *
 * @property string $id
 * @property array<string, int|null> $before
 * @property array<string, int|null> $after
 * @property string $reason
 * @property string $state
 * @property string $by_id
 * @property string $by_name
 * @property string|null $agreed_by
 * @property string|null $why
 * @property Carbon $created_at
 */
class RuleChange extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['state' => 'asks', 'agreed_by' => null, 'why' => null];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }
}
