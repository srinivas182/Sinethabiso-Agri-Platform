<?php

namespace Modules\Weighing;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The questions at the scale, with the same rules on a page and on a phone. */
class Answers
{
    /** @var array<string, string> */
    public const SAY = [
        'product.*' => 'Choose what it is.', 'crates.*' => 'Write the weight.', 'crates.*.*' => 'Look at this weight again.', 'tare.*' => 'Write the weight of one empty crate.', 'agreed.*' => 'First the farmer must agree with the weight.',
        'grade.*' => 'Choose a grade.', 'reason.*' => 'Choose why.', 'kind.*' => 'Choose what is wrong.', 'now.*' => 'Write the right weight.', 'why.*' => 'Write why, in a few words.', 'answer.*' => 'Write a few words.', '*.*' => 'Look at this answer again.',
    ];

    /** @return array<string, mixed> */
    public static function rules(string $about): array
    {
        return match ($about) {
            'add' => [
                'product' => 'required|string|max:60', 'crates' => 'required|array|between:1,60', 'crates.*' => 'required|numeric|between:0.01,100000', 'tare' => 'nullable|numeric|between:0,500',
                'point' => 'nullable|uuid', 'agreed' => 'required|accepted', 'source' => 'nullable|in:hand,scale',
            ],
            'grade' => ['grade' => ['required', Rule::in(Weighing::GRADES)], 'reason' => ['required_if:grade,C,refused', 'nullable', Rule::in(Weighing::REASONS)]],
            'change' => ['kind' => ['required', Rule::in(Change::KINDS)], 'now' => 'required_if:kind,weight|nullable|numeric|between:0.01,1000000', 'why' => 'required|string|max:300'],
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

    /**
     * All crates together, without the empty ones.
     *
     * @param  list<float|int|string>  $crates
     */
    public static function net(array $crates, float $tare): float
    {
        return round(array_sum(array_map('floatval', $crates)) - $tare * count($crates), 2);
    }
}
