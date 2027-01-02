<?php

namespace Modules\Livestock;

use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** What this module knows about a farmer, in plain words, and what goes when the farmer wants to be forgotten. */
class MyData
{
    public static function add(PersonData $data): void
    {
        $data->add('livestock', 'Your animals', 'hen', ['animal_groups', 'animal_diary', 'animal_problems'], [
            ["SELECT k.name->>'en' AS kind, g.number, to_char(g.came_on, 'FMDD FMMonth YYYY') AS day FROM animal_groups g JOIN animal_kinds k ON k.id = g.kind_id WHERE g.farmer_id = ? ORDER BY g.came_on DESC", '{kind}: {number}, here since {day}.'],
            ["SELECT initcap(kind) AS kind, count, kg::float, medicine, to_char(on_day, 'FMDD FMMonth YYYY') AS day FROM animal_diary WHERE farmer_id = ? ORDER BY on_day DESC", '{kind} on {day}[: {count}][, {kg} kg][, {medicine}].'],
            ["SELECT kind, note, answer, to_char(created_at, 'FMDD FMMonth YYYY') AS day FROM animal_problems WHERE farmer_id = ? ORDER BY created_at DESC", 'You asked for help on {day}: {kind}[, "{note}"].[ Answer: {answer}]'],
        ], function (string $id): void {
            $photos = DB::table('animal_problems')->where('farmer_id', $id)->pluck('photo_path')->filter()->values()->all();
            DB::table('animal_problems')->where('farmer_id', $id)->update(['note' => null, 'answer' => null, 'photo_path' => null, 'closed_at' => DB::raw('coalesce(closed_at, now())')]);
            DB::table('animal_groups')->where('farmer_id', $id)->update(['name' => null]);
            DB::afterCommit(fn () => Storage::delete($photos));
        }, 'Your questions and their photos', 'How many animals and eggs there were', 'To count, without your name');
    }
}
