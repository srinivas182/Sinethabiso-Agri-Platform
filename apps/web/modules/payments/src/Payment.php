<?php

namespace Modules\Payments;

use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Farmers\Farmer;
use Modules\Weighing\Weighing;

/**
 * What one farmer gets in one run, with every slip that it is for.
 *
 * @property string $number
 * @property Carbon $made_on
 * @property string $run_id
 * @property string $farmer_id
 * @property string $area_id
 * @property string $area_path
 * @property int $gross
 * @property int $back
 * @property int $net
 * @property list<array{slip: string, day: string, product: string, picture: string, unit: string, grade: string, net: float, price: int, cents: int}> $lines
 * @property list<array{id: string, what: string, cents: int}> $backs
 * @property list<string> $looks
 * @property string $way_id
 * @property string $kind
 * @property string $last
 * @property string $state
 * @property string|null $why
 * @property string|null $service_id
 * @property Carbon|null $sent_at
 * @property Carbon|null $done_at
 * @property Carbon|null $banked_on
 * @property Carbon|null $asked_at
 * @property string|null $asked
 * @property string|null $answer
 * @property string|null $answered_by
 * @property-read Farmer $farmer
 * @property-read Area $area
 * @property-read Run $run
 */
class Payment extends Model
{
    public const PATTERN = '[Pp]'.Weighing::PATTERN;

    /** Why a payment came back. What to do stands on the page. */
    public const FAILS = ['account', 'phone', 'name', 'limit', 'stopped', 'other'];

    protected $primaryKey = 'number';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['made_on' => 'date', 'banked_on' => 'date', 'lines' => 'array', 'backs' => 'array', 'looks' => 'array', 'sent_at' => 'datetime', 'done_at' => 'datetime', 'asked_at' => 'datetime'];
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

    /** @return BelongsTo<Run, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    /** With the day, so that only one monthly part is read. */
    public static function numbered(string $number): ?self
    {
        $number = strtoupper($number);
        $day = str_starts_with($number, 'P') ? Weighing::dayOf(substr($number, 1)) : null;

        return $day === null ? null : self::query()->where('number', $number)->where('made_on', $day->toDateString())->first();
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

        return $query->where('made_on', $this->made_on->toDateString());
    }

    /** @return array<string, mixed> For the farmer and for who helps her */
    public function toPage(): array
    {
        return [
            'number' => $this->number, 'day' => ($this->done_at ?? $this->sent_at ?? $this->made_on)->toDateString(), 'gross' => $this->gross, 'back' => $this->back, 'net' => $this->net, 'lines' => $this->lines, 'backs' => $this->backs,
            'kind' => $this->kind, 'last' => $this->last, 'state' => $this->state, 'why' => $this->why, 'asked' => $this->asked_at === null ? null : ['words' => $this->asked, 'answer' => $this->answer, 'by' => $this->answered_by],
        ];
    }
}
