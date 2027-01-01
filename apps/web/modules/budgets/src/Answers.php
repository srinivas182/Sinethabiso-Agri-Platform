<?php

namespace Modules\Budgets;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The questions about costs and accounts, with the same rules on a page and on a phone. */
class Answers
{
    /** @var array<string, string> */
    public const SAY = [
        'kind.*' => 'Choose a picture.', 'what.*' => 'Write what it was for.', 'cents.*' => 'Write how much.', 'day.*' => 'Choose a day that is not in the future.', 'area.*' => 'Choose where.', 'paid.*' => 'Choose who paid.', 'photo.*' => 'Take the photo again.', 'pot.*' => 'Choose a pot.',
        'who.*' => 'Write who pays.', 'season.*' => 'Choose a season.', 'from.*' => 'Choose where it comes from.', 'to.*' => 'Choose where it goes.', 'reason.*' => 'Write why.', 'why.*' => 'Write why, in a few words.', 'code.*' => 'Write the 6 numbers from the app on your phone.',
        'name.*' => 'Write a name.', 'number.*' => 'Write the number of the account.', 'file.*' => 'Choose the file from the bank. At most 60 MB.', 'note.*' => 'Write a few words.', 'month.*' => 'Choose a month.', '*.*' => 'Look at this answer again.',
    ];

    /** @return array<string, mixed> */
    public static function rules(string $about): array
    {
        $cents = 'required|integer|between:1,100000000000';

        return match ($about) {
            'cost' => ['kind' => ['required', Rule::in(array_keys(Pots::KINDS))], 'what' => 'required|string|max:120', 'cents' => 'required|integer|between:1,1000000000', 'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow', 'after:-1 year'], 'area' => 'required|uuid', 'paid' => ['required', Rule::in(['company', 'own', 'later'])]],
            'decide' => ['yes' => 'required|boolean', 'why' => 'required_if:yes,false|nullable|string|max:200'],
            'why' => ['why' => 'required|string|min:3|max:200'],
            'income' => ['kind' => ['required', Rule::in(array_keys(Pots::INCOMES))], 'who' => 'required|string|max:120', 'what' => 'required|string|max:120'],
            'sum' => ['cents' => $cents, 'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow', 'after:-1 year'], 'area' => 'required|uuid'],
            'budget' => ['area' => 'required|uuid', 'kind' => ['present', 'nullable', Rule::in(['', 'food', ...array_keys(Pots::KINDS)])], 'season' => 'required|string|max:20', 'cents' => $cents],
            'move' => ['from' => ['required', Rule::in(array_keys(Pots::ALL))], 'to' => ['required', Rule::in(array_keys(Pots::ALL))], 'cents' => $cents, 'reason' => 'required|string|min:5|max:200'],
            'account' => ['name' => 'required|string|max:80', 'pot' => ['required', Rule::in(array_keys(Pots::ALL))], 'number' => 'required|string|min:4|max:30'],
            'file' => ['file' => 'required|file|max:61440'],
            'match' => ['about' => ['required', Rule::in(['cost', 'income', 'move', 'run'])], 'id' => 'required|uuid'],
            'note' => ['note' => 'required|string|min:3|max:150'],
            'month' => ['month' => 'required|date_format:Y-m-d'],
            'limits' => ['alone' => 'required|integer|between:0,10000000', 'big' => 'required|integer|between:1,1000000000|gt:alone'],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{array<string, mixed>|null, string|null}
     */
    public static function check(string $about, array $data): array
    {
        $check = Validator::make($data, self::rules($about), self::SAY);

        return $check->fails() ? [null, $check->errors()->first()] : [$check->validated(), null];
    }
}
