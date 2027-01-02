<?php

namespace Modules\Privacy;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One request of a person about the own data.
 *
 * @property string $id
 * @property string $number
 * @property string $farmer_id
 * @property string $card
 * @property string $area_id
 * @property string $area_path
 * @property string $kind
 * @property string|null $words
 * @property string $channel
 * @property string|null $asked_by_id
 * @property string $asked_by
 * @property string $state
 * @property Carbon $due_on
 * @property Carbon|null $erase_on
 * @property string|null $answer
 * @property string|null $done_by
 * @property Carbon|null $done_at
 * @property Carbon $created_at
 */
class Ask extends Model
{
    use HasUuids;

    public const KINDS = ['see', 'correct', 'erase', 'stop'];

    protected $table = 'privacy_requests';

    protected $guarded = [];

    protected $attributes = ['words' => null, 'asked_by_id' => null, 'state' => 'open', 'erase_on' => null, 'answer' => null, 'done_by' => null, 'done_at' => null];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'erase_on' => 'date', 'done_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return in_array($this->state, ['open', 'agreed'], true);
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'number' => $this->number, 'kind' => $this->kind, 'words' => $this->words, 'state' => $this->state, 'at' => $this->created_at->toIso8601String(), 'due' => $this->due_on->toDateString(), 'left' => (int) today()->diffInDays($this->due_on, false),
            'eraseOn' => $this->erase_on?->toDateString(), 'answer' => $this->answer, 'doneBy' => $this->done_by, 'doneAt' => $this->done_at?->toIso8601String(), 'channel' => $this->channel, 'askedBy' => $this->asked_by, 'card' => $this->card,
        ];
    }
}
