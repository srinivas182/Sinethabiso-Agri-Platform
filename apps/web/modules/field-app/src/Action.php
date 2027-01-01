<?php

namespace Modules\FieldApp;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $user_id
 * @property string $status
 * @property array<string, mixed> $result
 */
class Action extends Model
{
    protected $table = 'field_actions';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['result' => 'array', 'done_on_phone_at' => 'datetime', 'received_at' => 'datetime'];
    }
}
