<?php

namespace Modules\Funders;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Opens the results without an account, until a day. Only its print is kept.
 *
 * @property string $id
 * @property string $programme_id
 * @property string $for
 * @property string $hash
 * @property Carbon $ends_on
 * @property int $opened
 * @property Carbon|null $opened_at
 * @property Carbon|null $stopped_at
 * @property string $made_by
 * @property-read Programme $programme
 */
class Link extends Model
{
    use HasUuids;

    protected $table = 'programme_links';

    protected $guarded = ['id'];

    protected $hidden = ['hash'];

    protected $attributes = ['opened' => 0, 'opened_at' => null, 'stopped_at' => null];

    protected function casts(): array
    {
        return ['ends_on' => 'date', 'opened_at' => 'datetime', 'stopped_at' => 'datetime'];
    }

    /** @return BelongsTo<Programme, $this> */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    public function works(): bool
    {
        return $this->stopped_at === null && $this->ends_on->gte(today());
    }
}
