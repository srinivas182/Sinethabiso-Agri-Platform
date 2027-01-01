<?php

namespace Modules\Budgets;

/** Four kinds of money that never mix, and the accounts behind them. */
class Pots
{
    public const FARMERS = 'farmers';

    public const INCOME = 'income';

    public const COSTS = 'costs';

    public const DUTIES = 'duties';

    /** @var array<string, string> */
    public const ALL = ['farmers' => 'Farmer money', 'income' => 'Company income', 'costs' => 'Running costs', 'duties' => 'Money for others'];

    /** account => [number for the accountant, name] The first word is the pot. The database refuses a booking between two pots. */
    public const ACCOUNTS = [
        'farmers.bank' => ['1000', 'Farmer money in the bank'], 'farmers.back' => ['4100', 'Paid back by farmers, like feed'], 'farmers.putback' => ['1110', 'To be put back into farmer money'], 'farmers.owed' => ['2000', 'Owed to farmers'],
        'farmers.start' => ['3100', 'Farmer money from before'], 'farmers.moved' => ['3000', 'Farmer money from other pots'], 'farmers.food' => ['5000', 'Food bought from farmers'],
        'income.bank' => ['1010', 'Company income in the bank'], 'income.due' => ['1200', 'Buyers still pay'], 'income.start' => ['3110', 'Company income from before'], 'income.moved' => ['3010', 'Income given to other pots'], 'income.sales' => ['4000', 'Sales and other income'], 'income.fees' => ['5110', 'Bank fees of company income'],
        'costs.bank' => ['1020', 'Money for running costs in the bank'], 'costs.owed' => ['2020', 'Costs still to be paid'], 'costs.start' => ['3120', 'Money for costs from before'], 'costs.moved' => ['3020', 'Money for costs from other pots'], 'costs.spent' => ['5200', 'Running costs'],
        'duties.bank' => ['1030', 'Money for others in the bank'], 'duties.due' => ['1230', 'Still comes for others'], 'duties.owed' => ['2030', 'Owed to others, like tax and grants'], 'duties.start' => ['3130', 'Money for others from before'], 'duties.moved' => ['3030', 'Money for others from other pots'], 'duties.fees' => ['5130', 'Bank fees of money for others'],
    ];

    /** kind => [name, picture] What the programme spends money on. "food" is what farmers get, and comes from the payments. */
    public const KINDS = [
        'fuel' => ['Fuel', 'fuel'], 'transport' => ['Transport', 'truck'], 'seed' => ['Seed and plants', 'seed'], 'feed' => ['Feed', 'feed'], 'tools' => ['Tools', 'spanner'], 'water' => ['Water and power', 'can'], 'wages' => ['Wages', 'pair'],
        'rent' => ['Rent', 'house'], 'repair' => ['Repair', 'hammer'], 'training' => ['Training', 'board'], 'phone' => ['Phone and data', 'phone'], 'bank' => ['Bank fees', 'bank'], 'tax' => ['Tax', 'stamp'], 'other' => ['Something else', 'receipt'],
    ];

    /** kind => [name, pot] */
    public const INCOMES = ['sale' => ['Food sold', 'income'], 'plants' => ['Plants sold', 'income'], 'service' => ['Work for others', 'income'], 'other' => ['Something else', 'income'], 'grant' => ['Grant or money for others', 'duties']];
}
