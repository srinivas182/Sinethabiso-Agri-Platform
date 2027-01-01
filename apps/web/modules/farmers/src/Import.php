<?php

namespace Modules\Farmers;

use App\Models\User;
use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $area_id
 * @property string $added_by
 * @property string|null $path
 * @property string $status checked, working, done
 * @property int $rows
 * @property int $good
 * @property int $added
 * @property int $doubles
 * @property list<array{row: int, name: string, problem: string}> $problems
 * @property-read Area $area
 * @property-read User $person
 */
class Import extends Model
{
    use HasUuids;

    protected $table = 'farmer_imports';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'checked', 'added' => 0, 'doubles' => 0];

    protected function casts(): array
    {
        return ['problems' => 'array'];
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return BelongsTo<User, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
