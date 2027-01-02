<?php

namespace Modules\Support;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Somebody wants to be called.
 *
 * @property string $id
 * @property string $number
 * @property string|null $person_id
 * @property string|null $farmer_id
 * @property string $name
 * @property string $phone
 * @property string $about
 * @property string|null $words
 * @property string $state
 * @property string|null $by_id
 * @property string|null $by
 * @property string|null $answer
 * @property Carbon|null $done_at
 * @property Carbon $created_at
 */
class Call extends Model
{
    use HasUuids;

    /** What it is about: [words, picture] */
    public const ABOUT = ['sign-in' => ['I cannot sign in', 'phone'], 'phone' => ['My phone is lost or new', 'lost'], 'app' => ['The app does not work', 'spanner'], 'money' => ['My money or my slip', 'money'], 'other' => ['Something else', 'call']];

    protected $table = 'support_calls';

    protected $guarded = [];

    protected $attributes = ['person_id' => null, 'farmer_id' => null, 'words' => null, 'state' => 'open', 'by_id' => null, 'by' => null, 'answer' => null, 'done_at' => null];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'number' => $this->number, 'name' => $this->name, 'phone' => $this->phone, 'about' => self::ABOUT[$this->about][0] ?? $this->about, 'picture' => self::ABOUT[$this->about][1] ?? 'call', 'words' => $this->words, 'state' => $this->state, 'by' => $this->by, 'mine' => false, 'answer' => $this->answer, 'at' => $this->created_at->toIso8601String()];
    }
}
