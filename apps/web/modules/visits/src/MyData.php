<?php

namespace Modules\Visits;

use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;

/** What this module knows about a farmer, in plain words, and what goes when the farmer wants to be forgotten. */
class MyData
{
    public static function add(PersonData $data): void
    {
        $data->add('visits', 'Who visited you', 'boots', ['visits', 'farmer_rounds', 'tasks'], [
            ["SELECT by_name, note, to_char(visited_on, 'FMDD FMMonth YYYY') AS day FROM visits WHERE farmer_id = ? ORDER BY visited_on DESC", '{by_name} came on {day}.[ Note: {note}]'],
            ["SELECT words, for_name, to_char(created_at, 'FMDD FMMonth YYYY') AS day FROM tasks WHERE farmer_id = ? ORDER BY created_at DESC", 'A job for {for_name} about you, from {day}[: {words}].'],
        ], function (string $id): void {
            DB::table('visits')->where('farmer_id', $id)->update(['note' => null, 'about' => '[]']);
            DB::table('farmer_rounds')->where('farmer_id', $id)->delete();
            DB::table('tasks')->where('farmer_id', $id)->update(['words' => null, 'answer' => null, 'farmer_id' => null, 'cancelled_at' => DB::raw('CASE WHEN done_at IS NULL THEN coalesce(cancelled_at, now()) ELSE cancelled_at END')]);
        }, 'What was written down at visits', 'That a visit was made', 'To count, without your name');
    }
}
