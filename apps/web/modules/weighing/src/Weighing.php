<?php

namespace Modules\Weighing;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Farmers\Farmer;

/**
 * One slip: who brought what, and how much.
 *
 * @property string $number
 * @property Carbon $weighed_on
 * @property string $farmer_id
 * @property string $area_id
 * @property string $area_path
 * @property string|null $point_id
 * @property string $product
 * @property array<string, string> $name
 * @property string $picture
 * @property string $unit
 * @property list<float|int> $crates
 * @property string $tare
 * @property string $net
 * @property string $first_net
 * @property string $source
 * @property Carbon|null $hold_until
 * @property string|null $hold_why
 * @property string|null $grade
 * @property string|null $reason
 * @property string|null $photo_path
 * @property string|null $graded_by_id
 * @property string|null $graded_by
 * @property Carbon|null $graded_at
 * @property string|null $lot
 * @property Carbon|null $cancelled_at
 * @property string $by_id
 * @property string $by_name
 * @property Carbon $weighed_at
 * @property-read Farmer $farmer
 * @property-read Area $area
 * @property-read Point|null $point
 */
class Weighing extends Model
{
    public const GRADES = ['A', 'B', 'C', 'refused'];

    public const REASONS = ['dirty', 'rotten', 'small', 'insects', 'broken', 'other'];

    public const PATTERN = '[0-9]{6}-[2-9A-HJ-NP-Za-hj-np-z]{5}-[2-9A-HJ-NP-Za-hj-np-z]{5}';

    protected $primaryKey = 'number';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $attributes = [
        'point_id' => null, 'tare' => 0, 'source' => 'hand', 'hold_until' => null, 'hold_why' => null, 'grade' => null, 'reason' => null, 'photo_path' => null,
        'graded_by_id' => null, 'graded_by' => null, 'graded_at' => null, 'lot' => null, 'cancelled_at' => null,
    ];

    protected $hidden = ['photo_path'];

    protected function casts(): array
    {
        return ['weighed_on' => 'date', 'tare' => 'decimal:2', 'net' => 'decimal:2', 'first_net' => 'decimal:2', 'name' => 'array', 'crates' => 'array', 'hold_until' => 'date', 'graded_at' => 'datetime', 'cancelled_at' => 'datetime', 'weighed_at' => 'datetime'];
    }

    /** @return BelongsTo<Farmer, $this> */
    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return BelongsTo<Point, $this> */
    public function point(): BelongsTo
    {
        return $this->belongsTo(Point::class);
    }

    /** A phone without network makes its own number. With a million slips a day, two are the same once in about six years, and then the second is refused. */
    public static function newNumber(Carbon $day): string
    {
        $letters = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $some = fn (): string => implode('', array_map(fn () => $letters[random_int(0, 31)], range(1, 5)));

        return $day->format('ymd').'-'.$some().'-'.$some();
    }

    public static function dayOf(string $number): ?Carbon
    {
        if (preg_match('/^'.self::PATTERN.'$/', $number) !== 1) {
            return null;
        }
        $day = Carbon::createFromFormat('!ymd', substr($number, 0, 6));

        return $day !== null && $day->format('ymd') === substr($number, 0, 6) ? $day : null;
    }

    /** With the day, so that only one monthly part is read. */
    public static function numbered(string $number): ?self
    {
        $number = strtoupper($number);
        $day = self::dayOf($number);

        return $day === null ? null : self::query()->where('number', $number)->where('weighed_on', $day->toDateString())->first();
    }

    /** @param string $value */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        return self::numbered((string) $value);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query): Builder
    {
        parent::setKeysForSaveQuery($query);

        return $query->where('weighed_on', $this->weighed_on->toDateString());
    }

    /** Waits for a grade, is good, is refused, or never happened. */
    public function state(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'cancelled', $this->grade === null => 'waiting', $this->grade === 'refused' => 'refused', default => 'good'
        };
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return [
            'number' => $this->number, 'day' => $this->weighed_on->toDateString(), 'at' => $this->weighed_at->toIso8601String(), 'product' => $this->product, 'name' => $this->name, 'picture' => $this->picture, 'unit' => $this->unit,
            'net' => (float) $this->net, 'first' => (float) $this->first_net, 'grade' => $this->grade, 'reason' => $this->reason, 'hold' => $this->hold_until === null ? null : ['until' => $this->hold_until->toDateString(), 'why' => $this->hold_why],
            'state' => $this->state(), 'lot' => $this->lot, 'by' => $this->by_name,
        ];
    }
}
