<?php

namespace Modules\Approvals;

/** What a person may fill in here, and our words when something is missing. */
class Answers
{
    public const DECIDE = ['yes' => 'required|boolean', 'why' => 'required_if:yes,false|nullable|string|max:200', 'code' => 'nullable|string|max:20'];

    public const RULES = ['alone' => 'required|integer|between:0,10000000', 'big' => 'required|integer|between:1,1000000000', 'twice' => 'present|nullable|integer|between:1,100000000000', 'hours' => 'required|integer|between:4,336', 'reason' => 'required|string|min:5|max:200'];

    public const AUDIT = ['name' => 'required|string|min:3|max:120', 'area' => 'required|uuid', 'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from|before_or_equal:tomorrow'];

    public const POINT = ['what' => 'required|in:proof,finding', 'weight' => 'required|integer|between:1,3', 'title' => 'required|string|min:3|max:160', 'words' => 'required|string|min:5|max:2000', 'to' => 'required|uuid', 'due' => 'required|date_format:Y-m-d|after_or_equal:today|before:+1 year', 'kind' => 'nullable|string|max:20', 'about' => 'nullable|string|max:40', 'audit' => 'nullable|uuid', 'odd' => 'nullable|uuid'];

    /** @var array<string, string> */
    public const SAY = [
        'why.*' => 'Write why not, in a few words.', 'code.*' => 'Write the 6 numbers from the app on your phone.', 'person.*' => 'Choose a person.', 'from.*' => 'Choose the first day.', 'to.uuid' => 'Choose who answers.', 'to.required' => 'This is missing.', 'to.*' => 'Choose the last day.',
        'alone.*' => 'Write an amount.', 'big.*' => 'Write an amount.', 'twice.*' => 'Write an amount, or leave it empty.', 'hours.*' => 'Between 4 hours and 14 days.', 'reason.*' => 'Write why.',
        'name.*' => 'Write a name.', 'area.*' => 'Choose where.', 'title.*' => 'Write it in a few words.', 'words.*' => 'Write a little more.', 'due.*' => 'Choose a day.', 'kind.*' => 'Choose a picture.', 'many.*' => 'Between 1 and 100.', 'note.*' => 'Write what is not right.', 'file.*' => 'A PDF, a photo or a table, at most 12 MB.', '*.*' => 'Look at this answer again.',
    ];
}
