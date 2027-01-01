<?php

namespace Modules\Farmers;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $farmer_id
 * @property Purpose $purpose
 * @property bool $answer
 * @property string $words
 * @property string $language
 * @property string $asked_by_name
 * @property Carbon $answered_at
 */
class Consent extends Model
{
    use HasUuids;

    protected $table = 'farmer_consents';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['purpose' => Purpose::class, 'answer' => 'boolean', 'answered_at' => 'datetime'];
    }
}
