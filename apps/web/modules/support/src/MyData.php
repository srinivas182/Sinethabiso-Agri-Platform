<?php

namespace Modules\Support;

use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;

/** What this module knows about a farmer, in plain words, and what goes when the farmer wants to be forgotten. */
class MyData
{
    public static function add(PersonData $data): void
    {
        $data->add('support', 'When you asked for help', 'call', ['support_calls'], [
            ["SELECT to_char(created_at, 'FMDD FMMonth YYYY') AS day, words, answer FROM support_calls WHERE farmer_id = ? ORDER BY created_at DESC", 'You asked for a call on {day}[: {words}].[ Answer: {answer}]'],
            ["SELECT to_char(l.created_at, 'FMDD FMMonth YYYY') AS day, l.agent, l.why FROM support_looks l JOIN farmers f ON f.user_id = l.person_id WHERE f.id = ? ORDER BY l.created_at DESC", '{agent} helped you on {day}: {why}'],
        ], function (string $id): void {
            DB::table('support_calls')->where('farmer_id', $id)->delete();
        }, 'Your calls for help');
    }
}
