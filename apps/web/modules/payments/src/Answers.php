<?php

namespace Modules\Payments;

use App\Platform\Field\Produce;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The questions about money, with the same rules on a page and on a phone. */
class Answers
{
    public const KINDS = ['bank', 'shap', 'cash'];

    /** @var array<string, string> */
    public const SAY = [
        'kind.*' => 'Choose how the money comes.', 'bank.*' => 'Choose the bank.', 'number.*' => 'Write the number.', 'holder.*' => 'Write the name on the bank card.', 'cents.*' => 'Write what one costs in rand.', 'from.*' => 'Choose a day.', 'product.*' => 'Choose what it is.',
        'what.*' => 'Write what it is for.', 'rand.*' => 'Write how much.', 'part.*' => 'Choose how much of each payment.', 'sign.*' => 'Sign again, with fewer lines.', 'yes.*' => 'Say yes or no.', 'words.*' => 'Write it in a few words.', 'why.*' => 'Write why, in a few words.',
        'name.*' => 'Write a name, like "First half of February".', 'until.*' => 'Choose a day that is not in the future.', 'how.*' => 'Choose how to pay.', 'area.*' => 'Choose an area.', 'code.*' => 'Write the 6 numbers from the app on your phone.', '*.*' => 'Look at this answer again.',
    ];

    /** @return array<string, mixed> */
    public static function rules(string $about): array
    {
        $why = 'required|string|min:3|max:200';

        return match ($about) {
            'way' => ['kind' => ['required', Rule::in(self::KINDS)], 'bank' => ['required_if:kind,bank', 'nullable', Rule::in(array_keys(Ways::BANKS))], 'number' => 'required|string|max:20', 'holder' => 'required_if:kind,bank|nullable|string|max:80'],
            'back' => ['what' => 'required|string|max:120', 'rand' => 'required|numeric|between:1,100000', 'part' => ['required', 'integer', Rule::in([10, 20, 30, 50])]],
            'say' => ['yes' => 'required|boolean', 'sign' => ['nullable', 'string', 'max:6000', 'regex:/^[ML0-9 ]+$/']],
            'decide' => ['yes' => 'required|boolean', 'why' => 'required_if:yes,false|nullable|string|max:200'],
            'price' => ['product' => ['required', 'string', fn (string $name, mixed $value, \Closure $fail) => app(Produce::class)->find((string) $value) !== null || $fail(self::SAY['product.*'])], 'cents' => 'required|array:A,B,C', 'cents.A' => 'required|integer|between:1,1000000', 'cents.B' => 'required|integer|between:1,1000000', 'cents.C' => 'required|integer|between:1,1000000', 'from' => ['required', 'date_format:Y-m-d', 'after:-1 year', 'before:+1 year']],
            'run' => ['name' => 'required|string|max:80', 'area' => 'required|uuid', 'until' => 'required|date_format:Y-m-d|before_or_equal:today', 'how' => ['required', Rule::in(['service', 'file'])]],
            'question' => ['words' => 'nullable|string|max:300'],
            'answer' => ['words' => 'required|string|min:3|max:300'],
            'why' => ['why' => $why],
            'code' => ['code' => 'required|string|max:20'],
            'fail' => ['why' => ['required', Rule::in(Payment::FAILS)]],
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
