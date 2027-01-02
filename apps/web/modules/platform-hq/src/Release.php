<?php

namespace Modules\PlatformHq;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One version of the platform, signed outside of this server.
 *
 * @property string $id
 * @property int $number
 * @property string $version
 * @property int $from_number
 * @property string $stage
 * @property Carbon|null $stage_at
 * @property bool $urgent
 * @property Carbon $ends_on
 * @property string $manifest
 * @property array<string, string> $signatures
 * @property array<string, string> $files
 * @property list<string> $notes
 * @property string $made_by
 * @property Carbon $created_at
 */
class Release extends Model
{
    use HasUuids;

    public const STAGES = ['ready', 'test', 'few', 'all'];

    protected $table = 'platform_releases';

    protected $guarded = [];

    protected $attributes = ['stage' => 'ready', 'stage_at' => null];

    protected function casts(): array
    {
        return ['number' => 'integer', 'from_number' => 'integer', 'stage_at' => 'datetime', 'urgent' => 'boolean', 'ends_on' => 'date', 'signatures' => 'array', 'files' => 'array', 'notes' => 'array'];
    }

    /** @return list<string> The channels that get it now */
    public function channels(): array
    {
        $at = array_search($this->stage, self::STAGES, true);

        return $at === false ? [] : array_slice(self::STAGES, 1, $at);
    }

    public function next(): ?string
    {
        $at = array_search($this->stage, self::STAGES, true);

        return $at === false ? null : self::STAGES[$at + 1] ?? null;
    }
}
