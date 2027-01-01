<?php

namespace Modules\Distribution;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Farmers\Farmer;
use Modules\Nursery\Batch;
use Modules\Nursery\Nursery;

/**
 * @property string $id
 * @property string|null $wish_id
 * @property string|null $farmer_id
 * @property string|null $to_nursery_id
 * @property string $area_id
 * @property string $area_path
 * @property string $nursery_id
 * @property string $thing
 * @property string|null $batch_id
 * @property int $amount
 * @property string $state
 * @property string|null $stop_id
 * @property int|null $got
 * @property int $broken
 * @property string|null $proof
 * @property string|null $proof_name
 * @property string|null $sign
 * @property Carbon|null $given_at
 * @property string|null $given_by
 * @property string|null $planting_id
 * @property Carbon|null $planted_on
 * @property int|null $died
 * @property string|null $died_why
 * @property-read Farmer|null $farmer
 * @property-read Batch|null $batch
 * @property-read Stop|null $stop
 * @property-read Nursery|null $toNursery
 */
class Allotment extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = [
        'wish_id' => null, 'farmer_id' => null, 'to_nursery_id' => null, 'batch_id' => null, 'state' => 'set', 'stop_id' => null, 'got' => null, 'broken' => 0, 'proof' => null, 'proof_name' => null, 'sign' => null,
        'given_at' => null, 'given_by' => null, 'planting_id' => null, 'planted_on' => null, 'died' => null, 'died_why' => null,
    ];

    protected function casts(): array
    {
        return ['given_at' => 'datetime', 'planted_on' => 'date'];
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** @return BelongsTo<Stop, $this> */
    public function stop(): BelongsTo
    {
        return $this->belongsTo(Stop::class);
    }

    /** @return BelongsTo<Nursery, $this> */
    public function toNursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class, 'to_nursery_id');
    }
}
