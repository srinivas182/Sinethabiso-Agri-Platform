<?php

namespace Modules\Training;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $key
 * @property string $picture
 * @property array<string, string> $title
 * @property list<array{id: string, picture: string, text: array<string, string>}> $steps
 * @property list<array{id: string, text: array<string, string>, options: list<array{picture: string, text: array<string, string>}>, right: int}> $questions
 * @property list<string> $farms
 * @property list<int> $months
 * @property int $minutes
 * @property Carbon|null $published_at
 * @property string|null $checked_by
 * @property Carbon $updated_at
 */
class Lesson extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected $attributes = ['key' => null, 'farms' => '[]', 'months' => '[]', 'minutes' => 4, 'published_at' => null, 'checked_by' => null];

    protected function casts(): array
    {
        return ['title' => 'array', 'steps' => 'array', 'questions' => 'array', 'farms' => 'array', 'months' => 'array', 'published_at' => 'datetime'];
    }

    /** @return HasMany<LessonFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(LessonFile::class);
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    public function name(string $language = 'en'): string
    {
        return $this->title[$language] ?? $this->title['en'];
    }

    /** The languages in which nothing is missing. Half a lesson in a language helps nobody. */
    /** @return list<string> */
    public function languages(): array
    {
        $texts = $this->texts();

        return array_values(array_filter(array_keys($this->title), fn (string $one) => collect($texts)->every(fn (array $text) => filled($text[$one] ?? null))));
    }

    /** @return array<string, array<string, string>> Every text by its place: title, s1, q1, q1.0 */
    public function texts(): array
    {
        $texts = ['title' => $this->title];
        foreach ($this->steps as $step) {
            $texts[$step['id']] = $step['text'];
        }
        foreach ($this->questions as $question) {
            $texts[$question['id']] = $question['text'];
            foreach ($question['options'] as $n => $option) {
                $texts["{$question['id']}.{$n}"] = $option['text'];
            }
        }

        return $texts;
    }

    /** Two of three right is enough: this is a check for the trainer, not an exam. */
    public static function enough(int $right, int $of): bool
    {
        return $of > 0 && $right * 3 >= $of * 2;
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'id' => $this->id, 'picture' => $this->picture, 'title' => $this->title, 'steps' => $this->steps, 'questions' => $this->questions,
            'farms' => $this->farms, 'months' => $this->months, 'minutes' => $this->minutes, 'languages' => $this->languages(),
            'open' => $this->published_at !== null, 'checkedBy' => $this->checked_by,
            'files' => $this->files->map(fn (LessonFile $file) => $file->toPage())->values(),
        ];
    }
}
