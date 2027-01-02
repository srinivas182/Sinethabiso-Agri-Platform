<?php

namespace Modules\Privacy;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Data went where it should not. The law wants it told as soon as possible, so the page counts the hours.
 *
 * @property string $id
 * @property string $number
 * @property string $title
 * @property string $what
 * @property list<string> $data
 * @property string $people
 * @property Carbon $found_at
 * @property string|null $stopped
 * @property Carbon|null $stopped_at
 * @property string|null $regulator_number
 * @property Carbon|null $regulator_at
 * @property string|null $told
 * @property Carbon|null $told_at
 * @property string|null $learned
 * @property Carbon|null $closed_at
 * @property string $made_by
 */
class Breach extends Model
{
    use HasUuids;

    /** step => [column with words, column with the time] */
    public const STEPS = ['stopped' => ['stopped', 'stopped_at'], 'regulator' => ['regulator_number', 'regulator_at'], 'told' => ['told', 'told_at'], 'learned' => ['learned', 'closed_at']];

    public const DATA = ['names' => 'Names', 'phones' => 'Phone numbers', 'ids' => 'ID numbers', 'money' => 'Bank details or payments', 'places' => 'Places of farms', 'photos' => 'Photos', 'other' => 'Something else'];

    protected $table = 'privacy_breaches';

    protected $guarded = [];

    protected $attributes = ['data' => '[]', 'stopped' => null, 'stopped_at' => null, 'regulator_number' => null, 'regulator_at' => null, 'told' => null, 'told_at' => null, 'learned' => null, 'closed_at' => null];

    protected function casts(): array
    {
        return ['data' => 'array', 'found_at' => 'datetime', 'stopped_at' => 'datetime', 'regulator_at' => 'datetime', 'told_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        $steps = [];
        foreach (self::STEPS as $key => [$words, $at]) {
            $steps[] = ['key' => $key, 'words' => $this->{$words}, 'at' => $this->{$at}?->toIso8601String()];
        }

        return ['id' => $this->id, 'number' => $this->number, 'title' => $this->title, 'what' => $this->what, 'data' => array_map(fn (string $one): string => self::DATA[$one] ?? $one, $this->data), 'people' => $this->people, 'found' => $this->found_at->toIso8601String(), 'hours' => (int) $this->found_at->diffInHours($this->regulator_at ?? now(), true), 'steps' => $steps, 'by' => $this->made_by, 'closed' => $this->closed_at !== null];
    }
}
