<?php

namespace Modules\Crops;

use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** What this module knows about a farmer, in plain words, and what goes when the farmer wants to be forgotten. */
class MyData
{
    public static function add(PersonData $data): void
    {
        $data->add('crops', 'What you grow', 'spinach', ['plots', 'plantings', 'crop_diary', 'crop_problems'], [
            ['SELECT name, m2, CASE WHEN shape IS NULL THEN NULL ELSE \'yes\' END AS shape FROM plots WHERE farmer_id = ? ORDER BY created_at DESC', 'Field: {name}[, {m2} square metres][. We know its corners: {shape}].'],
            ["SELECT c.name->>'en' AS crop, p.plants, to_char(p.planted_on, 'FMDD FMMonth YYYY') AS day FROM plantings p JOIN crops c ON c.id = p.crop_id WHERE p.farmer_id = ? ORDER BY p.planted_on DESC", '{crop}[, {plants} plants], planted on {day}.'],
            ["SELECT CASE kind WHEN 'harvest' THEN 'Harvest' ELSE initcap(kind) END AS kind, kg::float, spray, to_char(on_day, 'FMDD FMMonth YYYY') AS day, by_name FROM crop_diary WHERE farmer_id = ? ORDER BY on_day DESC", '{kind} on {day}[, {kg} kg][, spray: {spray}]. Written by {by_name}.'],
            ["SELECT kind, note, answer, to_char(created_at, 'FMDD FMMonth YYYY') AS day FROM crop_problems WHERE farmer_id = ? ORDER BY created_at DESC", 'You asked for help on {day}: {kind}[, "{note}"].[ Answer: {answer}]'],
        ], function (string $id): void {
            $photos = DB::table('crop_problems')->where('farmer_id', $id)->pluck('photo_path')->filter()->values()->all();
            DB::table('crop_problems')->where('farmer_id', $id)->update(['note' => null, 'answer' => null, 'photo_path' => null, 'closed_at' => DB::raw('coalesce(closed_at, now())')]);
            DB::table('plots')->where('farmer_id', $id)->update(['name' => 'Field', 'shape' => null]);
            DB::afterCommit(fn () => Storage::delete($photos));
        }, 'The corners and names of your fields, your questions and their photos', 'What grew and was picked', 'To count, without your name');
    }
}
