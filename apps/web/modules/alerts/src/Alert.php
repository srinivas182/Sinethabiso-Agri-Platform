<?php

namespace Modules\Alerts;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something is wrong, and this person can do something about it.
 *
 * @property string $id
 * @property string $user_id
 * @property string $key
 * @property string $kind
 * @property string $tone
 * @property string $picture
 * @property string $title
 * @property string $text
 * @property string $href
 * @property Carbon $created_at
 * @property Carbon|null $seen_at
 * @property Carbon|null $told_at
 * @property Carbon|null $gone_at
 */
class Alert extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'seen_at' => 'datetime', 'told_at' => 'datetime', 'gone_at' => 'datetime'];
    }

    /** @param Builder<self> $query */
    public function scopeOpenFor(Builder $query, User $me): void
    {
        $query->where('user_id', $me->id)->whereNull('gone_at');
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'tone' => $this->tone, 'picture' => $this->picture, 'title' => $this->title, 'text' => $this->text, 'href' => $this->href, 'at' => $this->created_at->toIso8601String(), 'seen' => $this->seen_at !== null, 'gone' => $this->gone_at?->toIso8601String()];
    }
}
