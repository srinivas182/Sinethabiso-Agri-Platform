<?php

namespace Modules\PlatformHq;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What happened when a customer got a release.
 *
 * @property string $id
 * @property string $customer_id
 * @property int $number
 * @property string $result
 * @property string|null $why
 * @property Carbon $at
 */
class Install extends Model
{
    use HasUuids;

    /** Why an update did not stay. Fixed words, so that nothing else can travel in them. */
    public const WHY = [
        'signature' => 'The signature was not right', 'old' => 'It was older than what runs there', 'ends' => 'It was too old to install', 'from' => 'A step in between is missing',
        'space' => 'Too little space on the server', 'backup' => 'The backup did not work', 'files' => 'A file was not the one that was signed', 'pull' => 'The package did not arrive',
        'tables' => 'The new tables did not work', 'answer' => 'The new version did not answer', 'health' => 'A part did not work afterwards',
    ];

    public $timestamps = false;

    protected $table = 'platform_installs';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['number' => 'integer', 'at' => 'datetime'];
    }
}
