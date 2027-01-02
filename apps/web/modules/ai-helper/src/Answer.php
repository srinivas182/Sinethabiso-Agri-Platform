<?php

namespace Modules\AiHelper;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An answer of a person that is good for everybody. Farmers see it after an expert opened it.
 *
 * @property string $id
 * @property array<string, string> $question
 * @property array<string, string> $text
 * @property string $picture
 * @property string|null $from_question
 * @property string $made_by
 * @property string|null $made_by_id
 * @property string $area_id
 * @property string $area_path
 * @property Carbon|null $published_at
 * @property string|null $checked_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Answer extends Model
{
    use HasUuids;

    protected $table = 'helper_answers';

    protected $guarded = ['id'];

    protected $attributes = ['from_question' => null, 'published_at' => null, 'checked_by' => null];

    protected function casts(): array
    {
        return ['question' => 'array', 'text' => 'array', 'published_at' => 'datetime'];
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'question' => $this->question, 'text' => $this->text, 'picture' => $this->picture, 'madeBy' => $this->made_by, 'open' => $this->published_at !== null, 'checkedBy' => $this->checked_by];
    }
}
