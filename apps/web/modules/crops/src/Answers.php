<?php

namespace Modules\Crops;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The questions of a farm, with the same rules on a page and on a phone. */
class Answers
{
    /** @var array<string, string> */
    public const SAY = [
        'name.*' => 'Write a name for the plot.', 'm2.*' => 'Write how big it is, in square metres.', 'crop.*' => 'Choose a crop.', 'plants.*' => 'Write how many plants.',
        'day.*' => 'Choose a day that is not in the future.', 'kg.*' => 'Write how many kg.', 'spray.*' => 'Write the name on the bottle.', 'wait.*' => 'Write the waiting days on the bottle.',
        'reason.*' => 'Choose why.', 'kind.*' => 'Choose a picture.', 'note.*' => 'Write less.', '*.*' => 'Look at this answer again.',
    ];

    /** @return array<string, mixed> */
    public static function rules(string $about): array
    {
        $day = ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow', 'after:-60 years'];

        return match ($about) {
            'plot' => ['name' => 'required|string|max:60', 'm2' => 'nullable|integer|between:1,10000000', 'shape' => 'nullable|array|between:3,500', 'shape.*' => 'array|size:2', 'shape.*.0' => 'numeric|between:-90,90', 'shape.*.1' => 'numeric|between:-180,180'],
            'planting' => ['crop' => ['required', 'uuid', Rule::exists('crops', 'id')->whereNotNull('published_at')], 'plot' => 'nullable|uuid', 'variety' => 'nullable|string|max:60', 'day' => $day, 'plants' => 'nullable|integer|between:1,1000000'],
            'care' => ['kind' => ['required', Rule::in(Farm::CARE)], 'day' => [...$day, 'after:-1 year'], 'spray' => 'required_if:kind,spray|nullable|string|max:80', 'wait' => 'required_if:kind,spray|nullable|integer|between:0,365'],
            'harvest' => ['kg' => 'required|numeric|between:0.1,100000', 'day' => [...$day, 'after:-1 year']],
            'problem' => ['kind' => ['required', Rule::in(Problem::KINDS)], 'note' => 'nullable|string|max:300'],
            'end' => ['reason' => ['required', Rule::in(Planting::ENDS)]],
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

    public static function day(string $day): Carbon
    {
        // A phone that is an hour ahead at midnight writes tomorrow. That is today.
        return Carbon::parse($day)->min(today());
    }
}
