<?php

namespace Modules\Pilot;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A few wards that try the platform first.
 *
 * @property string $id
 * @property string $name
 * @property string $state
 * @property Carbon|null $from_on
 * @property int $weeks
 * @property array<string, int> $goals
 * @property bool $example
 * @property string|null $started_by
 * @property string|null $why_anyway
 * @property string|null $decision
 * @property string|null $why
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 */
class Pilot extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['state' => 'plan', 'from_on' => null, 'example' => false, 'started_by' => null, 'why_anyway' => null, 'decision' => null, 'why' => null, 'decided_by' => null, 'decided_at' => null];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'goals' => 'array', 'example' => 'boolean', 'decided_at' => 'datetime'];
    }

    /** The first week is 1. Before the start: 0 */
    public function week(): int
    {
        return $this->from_on === null || $this->from_on->isFuture() ? 0 : (int) $this->from_on->copy()->startOfWeek()->diffInWeeks(today()->startOfWeek()) + 1;
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'state' => $this->state, 'from' => $this->from_on?->toDateString(), 'weeks' => $this->weeks, 'week' => $this->week(), 'goals' => $this->goals, 'example' => $this->example,
            'startedBy' => $this->started_by, 'anyway' => $this->why_anyway, 'decision' => $this->decision, 'why' => $this->why, 'decidedBy' => $this->decided_by, 'decidedAt' => $this->decided_at?->toDateString(),
        ];
    }
}
