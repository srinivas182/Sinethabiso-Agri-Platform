<?php

namespace Modules\Distribution;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The questions about giving, with the same rules on a page and on a phone. */
class Answers
{
    /** @var array<string, string> */
    public const SAY = [
        'thing.*' => 'Choose what it is.', 'week.*' => 'Choose a week.', 'asked.*' => 'Write how many.', 'amount.*' => 'Write how many.', 'got.*' => 'Write how many.', 'broken.*' => 'Write how many are broken.',
        'proof.*' => 'Scan the card, or ask for a signature.', 'name.*' => 'Write who took it home.', 'sign.*' => 'Sign again, with fewer lines.', 'day.*' => 'Choose a day that is not in the future.', 'plants.*' => 'Write how many died.', 'why.*' => 'Choose why.', '*.*' => 'Look at this answer again.',
    ];

    /** @return array<string, mixed> */
    public static function rules(string $about): array
    {
        return match ($about) {
            'wish' => ['thing' => 'required|string|max:50', 'week' => ['required', 'date_format:Y-m-d', 'after:-8 days', 'before:+1 year'], 'asked' => 'required|integer|between:1,100000'],
            'load' => ['thing' => 'required|string|max:50', 'amount' => 'required|integer|between:0,10000000'],
            'give' => [
                'got' => 'required|integer|between:0,10000000', 'broken' => 'nullable|integer|between:0,10000000', 'proof' => ['required', Rule::in(Giving::PROOFS)], 'name' => 'required_if:proof,other|nullable|string|max:80',
                'sign' => ['required_if:proof,sign', 'nullable', 'string', 'max:6000', 'regex:/^[ML0-9 ]+$/'],
            ],
            'planted' => ['day' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow', 'after:-60 days']],
            'died' => ['plants' => 'required|integer|between:0,10000000', 'why' => ['required_unless:plants,0', 'nullable', Rule::in(Giving::DEATHS)]],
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
