<?php

namespace Modules\Nursery;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The questions in a nursery, with the same rules on a page and on a phone. */
class Answers
{
    /** @var array<string, string> */
    public const SAY = [
        'place.*' => 'Choose a place.', 'lot.*' => 'Choose the seed.', 'trays.*' => 'Write how many trays.', 'day.*' => 'Choose a day that is not in the future.', 'alive.*' => 'Write how many plants you counted.',
        'plants.*' => 'Write how many plants.', 'reason.*' => 'Choose why.', 'spray.*' => 'Write the name on the bottle.', 'wait.*' => 'Write the waiting days on the bottle.',
        'points.*' => 'Say good or not good for each picture.', 'result.*' => 'Choose what happens now.', 'note.*' => 'Write why, in a few words.', '*.*' => 'Look at this answer again.',
    ];

    /** @return array<string, mixed> */
    public static function rules(string $about): array
    {
        $day = ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow', 'after:-60 days'];

        return match ($about) {
            'sow' => ['lot' => 'required|uuid', 'place' => 'required|uuid', 'trays' => 'required|integer|between:1,20000', 'day' => $day],
            'water', 'feed' => ['day' => $day],
            'spray' => ['day' => $day, 'spray' => 'required|string|max:80', 'wait' => 'required|integer|between:0,365'],
            'count' => ['alive' => 'required|integer|between:0,4000000', 'day' => $day],
            'move' => ['place' => 'required|uuid', 'day' => $day],
            'step' => ['step' => 'required|string|max:20', 'alive' => 'nullable|integer|between:0,4000000', 'day' => $day],
            'lose' => ['plants' => 'required|integer|between:1,4000000', 'reason' => ['required', Rule::in(Growing::LOSSES)], 'day' => $day],
            'check' => [
                'points' => 'required|array:'.implode(',', Growing::POINTS), ...array_fill_keys(array_map(fn (string $one): string => "points.{$one}", Growing::POINTS), 'required|boolean'),
                'result' => 'required|in:yes,later,no', 'note' => 'required_unless:result,yes|nullable|string|max:300',
            ],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{array<string, mixed>|null, string|null} the clean answers, or the first thing that is wrong
     */
    public static function check(string $about, array $data): array
    {
        $check = Validator::make($data, self::rules($about), self::SAY);

        return $check->fails() ? [null, $check->errors()->first()] : [$check->validated(), null];
    }
}
