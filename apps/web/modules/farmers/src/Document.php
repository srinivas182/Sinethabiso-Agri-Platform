<?php

namespace Modules\Farmers;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $farmer_id
 * @property string $kind
 * @property string $path
 * @property string $type
 * @property int $size
 * @property Carbon $created_at
 */
class Document extends Model
{
    use HasUuids;

    public const KINDS = ['id' => 'ID book or card', 'land' => 'Permission for the land', 'bank' => 'Letter of the bank', 'other' => 'Something else'];

    protected $table = 'farmer_documents';

    protected $guarded = ['id'];
}
