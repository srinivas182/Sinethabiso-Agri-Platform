<?php

namespace Modules\Approvals;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Some things of one kind, chosen by chance.
 *
 * @property string $id
 * @property string $audit_id
 * @property string $kind
 * @property int $wanted
 * @property int|null $total
 * @property string $seed
 * @property string $by_name
 * @property-read Audit $audit
 */
class Sample extends Model
{
    use HasUuids;

    protected $table = 'audit_samples';

    protected $guarded = [];

    protected $attributes = ['total' => null];

    /** @return BelongsTo<Audit, $this> */
    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class);
    }

    /** @return HasMany<Item, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class)->orderBy('place');
    }
}
