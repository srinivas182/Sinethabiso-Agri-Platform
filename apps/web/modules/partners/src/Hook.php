<?php

namespace Modules\Partners;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where we tell a partner that something happened.
 *
 * @property string $id
 * @property string $partner_id
 * @property string $url
 * @property string $secret
 * @property list<string> $steps
 * @property int $fails
 * @property Carbon|null $off_at
 * @property-read Partner $partner
 */
class Hook extends Model
{
    use HasUuids;

    protected $table = 'partner_hooks';

    protected $guarded = [];

    protected $hidden = ['secret'];

    protected $attributes = ['fails' => 0, 'off_at' => null];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'steps' => 'array', 'off_at' => 'datetime'];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
