<?php

namespace Modules\PhotoAi;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * One question to the photo AI, and what the officer thought of the answer.
 *
 * @property string $id
 * @property string $problem_id
 * @property string $farmer_id
 * @property string $area_path
 * @property string $crop
 * @property string $service
 * @property bool $example
 * @property string $status
 * @property string|null $message
 * @property list<array{key: string, name: string, latin: string|null, sure: int}> $suggestions
 * @property string|null $token
 * @property string|null $right
 * @property bool|null $agreed
 * @property string $asked_by
 * @property string|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 */
class Look extends Model
{
    use HasUuids;

    public const NONE = 'none';

    protected $table = 'photo_looks';

    protected $guarded = [];

    protected $hidden = ['token'];

    protected $attributes = ['example' => false, 'status' => 'waiting', 'message' => null, 'suggestions' => '[]', 'token' => null, 'right' => null, 'agreed' => null, 'decided_by' => null, 'decided_at' => null];

    protected function casts(): array
    {
        return ['example' => 'boolean', 'suggestions' => 'array', 'agreed' => 'boolean', 'decided_at' => 'datetime', 'token' => 'encrypted', 'sent_at' => 'datetime'];
    }

    /** The photo never came from the phone, or the queue lost it. */
    public function lost(): bool
    {
        return $this->status === 'waiting' && $this->created_at->lt(now()->subDays(3));
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        $lost = $this->lost();

        return ['id' => $this->id, 'status' => $lost ? 'failed' : $this->status, 'message' => $lost ? 'No answer came.' : $this->message, 'example' => $this->example, 'suggestions' => $this->suggestions, 'right' => $this->right, 'by' => $this->decided_by,
            'wait' => $this->status === 'waiting' && ! $lost ? URL::temporarySignedRoute('photo-ai.waiting', now()->addHour(), ['look' => $this->id], absolute: false) : null];
    }
}
