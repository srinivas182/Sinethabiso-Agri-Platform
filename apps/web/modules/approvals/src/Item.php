<?php

namespace Modules\Approvals;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One thing that the auditor looks at.
 *
 * @property string $id
 * @property string $sample_id
 * @property int $place
 * @property string $kind
 * @property string $about
 * @property string $label
 * @property int|null $cents
 * @property bool|null $ok
 * @property string|null $note
 * @property string|null $by_name
 * @property Carbon|null $seen_at
 * @property-read Sample $sample
 */
class Item extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'audit_items';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['ok' => 'boolean', 'seen_at' => 'datetime'];
    }

    /** @return BelongsTo<Sample, $this> */
    public function sample(): BelongsTo
    {
        return $this->belongsTo(Sample::class);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'place' => $this->place, 'kind' => $this->kind, 'about' => $this->about, 'label' => $this->label, 'cents' => $this->cents, 'ok' => $this->ok, 'note' => $this->note, 'by' => $this->by_name];
    }
}
