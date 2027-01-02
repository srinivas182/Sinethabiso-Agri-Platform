<?php

namespace Modules\AiHelper;

use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;

/** What this module knows about a farmer, in plain words, and what goes when the farmer wants to be forgotten. */
class MyData
{
    public static function add(PersonData $data): void
    {
        $data->add('ai-helper', 'What you asked', 'mic', ['helper_questions'], [
            ["SELECT words, reply, to_char(created_at, 'FMDD FMMonth YYYY') AS day FROM helper_questions WHERE farmer_id = ? ORDER BY created_at DESC", 'On {day}: "{words}"[ Answer: {reply}]'],
        ], function (string $id): void {
            DB::table('helper_questions')->where('farmer_id', $id)->delete();
        }, 'All your questions', years: 1);
    }
}
