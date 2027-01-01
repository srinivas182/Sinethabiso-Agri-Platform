<?php

namespace Modules\Weighing;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody says that a slip is wrong, and another person decides.
 *
 * @property string $id
 * @property string $number
 * @property string $area_path
 * @property string $kind
 * @property string $was
 * @property string|null $now
 * @property string $reason
 * @property string $asked_by_id
 * @property string $asked_by
 * @property bool|null $accepted
 * @property string|null $answer
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 */
class Change extends Model
{
    use HasUuids;

    public const KINDS = ['weight', 'cancel'];

    /** A farmer who thinks that her slip is not right. */
    public const QUESTION = 'question';

    protected $table = 'weighing_changes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['was' => 'decimal:2', 'now' => 'decimal:2', 'accepted' => 'boolean', 'decided_at' => 'datetime'];
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'number' => $this->number, 'kind' => $this->kind, 'was' => (float) $this->was, 'now' => $this->now === null ? null : (float) $this->now, 'reason' => $this->reason,
            'asked' => $this->asked_by, 'at' => $this->created_at->toIso8601String(), 'accepted' => $this->accepted, 'answer' => $this->answer, 'decided' => $this->decided_by, 'open' => $this->decided_at === null,
        ];
    }
}
