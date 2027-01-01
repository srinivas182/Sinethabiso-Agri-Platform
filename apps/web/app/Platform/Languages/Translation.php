<?php

namespace App\Platform\Languages;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $language
 * @property string $key
 * @property string|null $text
 * @property string|null $checked_for
 * @property string|null $checked_by
 * @property string|null $voice_path
 * @property string|null $voice_for
 */
class Translation extends Model
{
    use HasUuids;

    protected $fillable = ['language', 'key', 'text', 'checked_for', 'checked_by', 'voice_path', 'voice_for'];
}
