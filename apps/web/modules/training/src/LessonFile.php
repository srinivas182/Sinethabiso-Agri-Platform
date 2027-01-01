<?php

namespace Modules\Training;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A short video, a video in sign language, or a recorded voice for one part.
 *
 * @property string $id
 * @property string $lesson_id
 * @property string $kind
 * @property string $language
 * @property string $part
 * @property string $path
 * @property string $type
 * @property int $size
 */
class LessonFile extends Model
{
    use HasUuids;

    /** South African Sign Language, an official language since 2023. */
    public const SIGN = 'sfs';

    protected $guarded = ['id'];

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'language' => $this->language, 'part' => $this->part, 'type' => $this->type, 'size' => $this->size, 'url' => "/api/v1/lesson-files/{$this->id}"];
    }
}
