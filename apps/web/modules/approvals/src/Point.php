<?php

namespace Modules\Approvals;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The auditor asks for a proof, or writes what must become better. One person answers until a day.
 *
 * @property string $id
 * @property string|null $audit_id
 * @property string $what
 * @property int $weight
 * @property string $title
 * @property string|null $kind
 * @property string|null $about
 * @property string|null $label
 * @property string $to_id
 * @property string $to_name
 * @property Carbon $due_on
 * @property string $state
 * @property string $by_id
 * @property string $by_name
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 * @property-read Audit|null $audit
 */
class Point extends Model
{
    use HasUuids;

    protected $table = 'audit_points';

    protected $guarded = [];

    protected $attributes = ['weight' => 1, 'kind' => null, 'about' => null, 'label' => null, 'state' => 'asked', 'closed_at' => null, 'audit_id' => null];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<Audit, $this> */
    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class);
    }

    /** @return HasMany<Said, $this> */
    public function words(): HasMany
    {
        return $this->hasMany(Said::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'what' => $this->what, 'weight' => $this->weight, 'title' => $this->title, 'label' => $this->label, 'to' => $this->to_name, 'due' => $this->due_on->toDateString(), 'late' => $this->state === 'asked' && $this->due_on->lt(today()), 'state' => $this->state, 'by' => $this->by_name, 'at' => $this->created_at->toIso8601String(), 'audit' => $this->audit_id];
    }
}
