<?php

namespace Modules\Budgets;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A bank account of the customer. One for each pot. We keep only its last four numbers.
 *
 * @property string $id
 * @property string $name
 * @property string $pot
 * @property string $last
 * @property int|null $balance
 * @property Carbon|null $balance_on
 */
class BankAccount extends Model
{
    use HasUuids;

    protected $table = 'bank_accounts';

    protected $guarded = [];

    protected $attributes = ['balance' => null, 'balance_on' => null];

    protected function casts(): array
    {
        return ['balance_on' => 'date'];
    }
}
