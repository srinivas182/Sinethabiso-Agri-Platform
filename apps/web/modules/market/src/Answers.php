<?php

namespace Modules\Market;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Weighing\Weighing;

/** What a person may fill in at the market, and our words when something is missing. */
class Answers
{
    /** @var array<string, string> */
    public const SAY = [
        'lines.required' => 'Your basket is empty.', 'lines.*.amount.*' => 'Write how much.', 'lines.*.got.*' => 'Write how much the buyer took.', 'lines.*' => 'Your basket is empty.', 'day.*' => 'Choose a day.', 'note.*' => 'Write it shorter.', 'off.*' => 'Choose how much cheaper.', 'how.*' => 'Choose what happens with it.', 'why.*' => 'Write why, in a few words.',
        'name.*' => 'Write a name.', 'kind.*' => 'Choose a picture.', 'person.*' => 'Write who buys there.', 'phone.*' => 'Write a phone number like 082 123 4567.', 'email.*' => 'Write an email that nobody else here uses.', 'address.*' => 'Write where the car must go.', 'area.*' => 'Choose where.', 'days.*' => 'Between 0 and 60 days.', 'limit.*' => 'Write an amount.',
        'driver.*' => 'Choose a driver.', 'orders.*' => 'Choose at least one order.', 'proof.*' => 'Ask for a signature, or write a name.', 'sign.*' => 'Sign again, with fewer lines.', 'words.*' => 'Write what was not good.', 'photo.*' => 'Take the photo again.', 'amount.*' => 'Write how much.', 'weekday.*' => 'Choose a day of the week.',
        'cents.*' => 'Write all three prices.', 'from.*' => 'Choose a day.', 'to.*' => 'Choose the last day, after the first one.', 'charity.*' => 'Write the number in the public register.', 'place.*' => 'Choose where the car must go.', 'note.max' => 'Write it shorter.', 'product.*' => 'Choose what it is.', '*.*' => 'Look at this answer again.',
    ];

    /** @return array<string, mixed> */
    public static function rules(string $about): array
    {
        $grade = ['required', Rule::in(['A', 'B', 'C'])];

        return match ($about) {
            'book' => ['day' => 'required|date_format:Y-m-d', 'place' => 'nullable|uuid', 'note' => 'nullable|string|max:200', 'lines' => 'required|array|min:1|max:40', 'lines.*.product' => 'required|string|max:60', 'lines.*.grade' => $grade, 'lines.*.off' => 'required|integer|between:0,90', 'lines.*.price' => 'required|integer|min:1', 'lines.*.amount' => 'required|integer|between:1,1000000'],
            'join' => ['name' => 'required|string|min:2|max:120', 'kind' => ['required', Rule::in(array_keys(Buyer::KINDS))], 'person' => 'required|string|min:2|max:120', 'phone' => 'required|string|max:20', 'address' => 'required|string|min:4|max:200', 'area' => 'required|uuid|exists:areas,id', 'charity' => 'required_if:kind,charity|nullable|string|min:4|max:40'],
            'contract' => ['product' => 'required|string|max:60', 'grade' => $grade, 'amount' => 'required|integer|between:1,1000000', 'weekday' => 'required|integer|between:1,7', 'from' => 'required|date_format:Y-m-d|after:today|before:+1 year', 'to' => 'required|date_format:Y-m-d|after:from|before:+2 years', 'note' => 'nullable|string|max:300', 'place' => 'nullable|uuid'],
            'place' => ['name' => 'required|string|max:80', 'address' => 'required|string|min:4|max:200', 'area' => 'required|uuid|exists:areas,id'],
            'person' => ['name' => 'required|string|min:2|max:120', 'phone' => 'required|string|max:20'],
            'elsewhere' => ['product' => 'required|string|max:60', 'place' => 'required|string|max:80', 'cents' => 'required|integer|between:1,10000000', 'day' => 'required|date_format:Y-m-d|before_or_equal:today'],
            'gift' => ['charity' => 'required|uuid', 'day' => 'required|date_format:Y-m-d|after_or_equal:today'],
            'claim' => ['line' => 'required|uuid', 'amount' => 'required|integer|min:1', 'words' => 'required|string|min:3|max:300', 'photo' => 'nullable|file|max:12288'],
            'weekly' => ['product' => 'required|string|max:60', 'grade' => $grade, 'amount' => 'required|integer|between:1,1000000', 'weekday' => 'required|integer|between:1,7'],
            'price' => ['product' => 'required|string|max:60', 'cents' => 'required|array:A,B,C', 'cents.A' => 'required|integer|between:1,10000000', 'cents.B' => 'required|integer|between:1,10000000', 'cents.C' => 'required|integer|between:1,10000000', 'from' => 'required|date_format:Y-m-d|after_or_equal:today|before:+1 year'],
            'buyer' => ['name' => 'required|string|max:120', 'kind' => ['required', Rule::in(array_keys(Buyer::KINDS))], 'person' => 'required|string|max:120', 'phone' => 'required|string|max:20', 'email' => 'nullable|email|max:200|unique:users,email', 'address' => 'required|string|min:4|max:200', 'area' => 'required|uuid', 'days' => 'required|integer|between:0,60', 'limit' => 'required|integer|between:0,10000000000'],
            'plan' => ['driver' => 'required|uuid', 'day' => 'required|date_format:Y-m-d|after_or_equal:today', 'car' => 'nullable|string|max:40', 'orders' => 'required|array|min:1|max:60', 'orders.*' => 'required|uuid|distinct'],
            'load' => ['offer' => ['required', 'regex:/^L'.Weighing::PATTERN.'$/'], 'amount' => 'required|integer|between:0,10000000'],
            'hand' => [
                'lines' => 'present|array|max:60', 'lines.*.id' => 'required|uuid', 'lines.*.got' => 'required|integer|between:0,10000000', 'lines.*.why' => ['nullable', Rule::in(Drives::WHY)],
                'proof' => ['required', Rule::in(Drives::PROOFS)], 'name' => 'required|string|max:80', 'sign' => ['required_if:proof,sign', 'nullable', 'string', 'max:6000', 'regex:/^[ML0-9 ]+$/'],
            ],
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
