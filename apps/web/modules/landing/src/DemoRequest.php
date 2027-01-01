<?php

namespace Modules\Landing;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property string $organisation
 * @property string $contact
 * @property string $size
 * @property string $language
 * @property string $status
 * @property Carbon $created_at
 */
class DemoRequest extends Model
{
    use HasUuids;

    /** How many farmers, as the visitor chose it. */
    public const SIZES = ['to-500', 'to-5000', 'to-50000', 'more'];

    public const STATUSES = ['new', 'called', 'done'];

    public const MONTHS_KEPT = 12;

    protected $fillable = ['name', 'organisation', 'contact', 'size', 'language', 'status'];

    protected $attributes = ['status' => 'new'];

    /** The form promises it: after a year a name and a number are erased. */
    public static function eraseOld(): int
    {
        return self::where('created_at', '<', now()->subMonths(self::MONTHS_KEPT))->delete();
    }
}
