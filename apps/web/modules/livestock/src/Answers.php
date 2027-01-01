<?php

namespace Modules\Livestock;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The questions about animals, with the same rules on a page and on a phone. */
class Answers
{
    public const WATERS = ['clear', 'green', 'dark', 'brown'];

    /** @var array<string, string> */
    public const SAY = [
        'animals.*' => 'Choose a picture.', 'name.*' => 'Write a shorter name.', 'number.*' => 'Write how many.', 'weeks.*' => 'Write how many weeks old.', 'day.*' => 'Choose a day that is not in the future.',
        'count.*' => 'Write how many.', 'broken.*' => 'Write how many are broken.', 'kg.*' => 'Write how many kg.', 'medicine.*' => 'Write the name on the label.',
        'waitEggs.*' => 'Write the waiting days for eggs.', 'waitMeat.*' => 'Write the waiting days for meat.', 'temperature.*' => 'Write the warmth of the water, like 24.', 'colour.*' => 'Choose the colour of the water.',
        'reason.*' => 'Choose why.', 'kind.*' => 'Choose a picture.', 'note.*' => 'Write less.', '*.*' => 'Look at this answer again.',
    ];

    /** @return array<string, mixed> */
    public static function rules(string $about, ?Group $group = null): array
    {
        $day = ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow', 'after:-3 years'];
        $type = $group?->kind->type;

        return match ($about) {
            'add' => ['animals' => ['required', 'uuid', Rule::exists('animal_kinds', 'id')->whereNotNull('published_at')], 'name' => 'nullable|string|max:60', 'number' => 'required|integer|between:1,1000000', 'weeks' => 'nullable|integer|between:0,300', 'day' => $day],
            'day' => [
                'kind' => ['required', Rule::in(match ($type) {
                    'eggs' => ['eggs', 'feed', 'water', 'dead', 'sold'], 'fish' => ['feed', 'pond', 'dead', 'sold'], default => ['feed', 'water', 'dead', 'sold']
                })],
                'day' => $day, 'count' => 'required_if:kind,eggs,dead,sold|nullable|integer|between:0,1000000', 'broken' => 'nullable|integer|min:0|lte:count',
                'kg' => 'nullable|numeric|between:0.1,100000', 'temperature' => 'nullable|numeric|between:0,45', 'colour' => ['required_if:kind,pond', 'nullable', Rule::in(self::WATERS)],
            ],
            'medicine' => [
                'kind' => 'required|in:medicine,vaccine', 'day' => $day, 'medicine' => 'required|string|max:80',
                'waitEggs' => ($type === 'eggs' ? 'required' : 'nullable').'|integer|between:0,365', 'waitMeat' => 'required|integer|between:0,365',
            ],
            'problem' => ['kind' => ['required', Rule::in($type === 'fish' ? Problem::FISH : Problem::BIRDS)], 'note' => 'nullable|string|max:300'],
            'end' => ['reason' => ['required', Rule::in(Group::ENDS)]],
            default => [],
        };
    }

    /**
     * What rules alone cannot see: nobody has more dead birds than birds.
     *
     * @param  array<string, mixed>  $data
     */
    public static function wrong(Group $group, array $data): ?string
    {
        $count = (int) ($data['count'] ?? 0);

        return match (true) {
            in_array($data['kind'], ['dead', 'sold'], true) && $count < 1 => 'Write how many.',
            in_array($data['kind'], ['dead', 'sold'], true) && $count > $group->number => "There are only {$group->number} now. Look at the number again.",
            // Somebody may gather a few days at once, but not more.
            $data['kind'] === 'eggs' && $count > max(1, $group->number) * 7 => "That is too many eggs for {$group->number} hens. Look at the number again.",
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{array<string, mixed>|null, string|null} the clean answers, or the first thing that is wrong
     */
    public static function check(string $about, array $data, ?Group $group = null): array
    {
        $check = Validator::make($data, self::rules($about, $group), self::SAY);

        return $check->fails() ? [null, $check->errors()->first()] : [$check->validated(), null];
    }

    public static function day(string $day): Carbon
    {
        // A phone that is an hour ahead at midnight writes tomorrow. That is today.
        return Carbon::parse($day)->min(today());
    }
}
