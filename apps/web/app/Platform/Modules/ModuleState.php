<?php

namespace App\Platform\Modules;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $key
 * @property bool $is_on
 */
class ModuleState extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'is_on'];

    protected function casts(): array
    {
        return ['is_on' => 'boolean'];
    }
}
