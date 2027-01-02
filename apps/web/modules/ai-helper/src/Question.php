<?php

namespace Modules\AiHelper;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One question, and what was answered. It is the log as well: an auditor reads here what the helper said.
 *
 * @property string $id
 * @property string $asker_id
 * @property string|null $farmer_id
 * @property string $area_id
 * @property string $area_path
 * @property string $words
 * @property string $language
 * @property bool $voice
 * @property string $channel
 * @property bool $office
 * @property string $state
 * @property string $kind
 * @property string|null $topic
 * @property array<string, mixed> $answer
 * @property string $found_by
 * @property bool|null $helped
 * @property bool $for_expert
 * @property string|null $reply
 * @property string|null $replied_by_id
 * @property string|null $replied_by
 * @property Carbon|null $replied_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Question extends Model
{
    use HasUuids;

    /** thinking, done, asked (a person must answer), replied, or nothing (we could not do anything with it) */
    public const THINKING = 'thinking';

    public const ASKED = 'asked';

    protected $table = 'helper_questions';

    protected $guarded = [];

    protected $attributes = ['farmer_id' => null, 'voice' => false, 'office' => false, 'topic' => null, 'answer' => '{}', 'found_by' => 'words', 'helped' => null, 'for_expert' => false, 'reply' => null, 'replied_by_id' => null, 'replied_by' => null, 'replied_at' => null];

    protected function casts(): array
    {
        return ['voice' => 'boolean', 'office' => 'boolean', 'answer' => 'array', 'helped' => 'boolean', 'for_expert' => 'boolean', 'replied_at' => 'datetime'];
    }

    /** The queue lost it. Nobody waits for ever. */
    public function lost(): bool
    {
        return $this->state === self::THINKING && $this->created_at->lt(now()->subMinutes(2));
    }
}
