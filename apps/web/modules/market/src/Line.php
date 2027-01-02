<?php

namespace Modules\Market;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One kind of food in an order.
 *
 * @property string $id
 * @property string $order_id
 * @property string $product
 * @property string $name
 * @property string $picture
 * @property string $unit
 * @property string $grade
 * @property int $off
 * @property int $price
 * @property int $asked
 * @property int $amount
 * @property int|null $got
 * @property string|null $why
 * @property string|null $contract_id
 * @property-read Collection<int, Pick> $picks
 */
class Line extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'market_lines';

    protected $guarded = [];

    protected $attributes = ['contract_id' => null, 'off' => 0, 'got' => null, 'why' => null];

    /** @return HasMany<Pick, $this> */
    public function picks(): HasMany
    {
        return $this->hasMany(Pick::class)->orderBy('offer');
    }

    /** @return array<string, mixed> */
    public function toPage(): array
    {
        return ['id' => $this->id, 'product' => $this->product, 'name' => $this->name, 'picture' => $this->picture, 'unit' => $this->unit, 'grade' => $this->grade, 'off' => $this->off, 'price' => $this->price, 'asked' => $this->asked, 'amount' => $this->amount, 'got' => $this->got, 'why' => $this->why, 'contract' => $this->contract_id !== null];
    }
}
