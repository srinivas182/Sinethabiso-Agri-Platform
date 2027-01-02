<?php

namespace Modules\Distribution;

use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;

/** What this module knows about a farmer, in plain words, and what goes when the farmer wants to be forgotten. */
class MyData
{
    public static function add(PersonData $data): void
    {
        $data->add('distribution', 'Your seedlings', 'tray', ['wishes', 'allotments'], [
            ["SELECT thing, asked, to_char(week, 'FMDD FMMonth YYYY') AS day FROM wishes WHERE farmer_id = ? ORDER BY week DESC", 'You asked for {asked} plants for the week of {day}.'],
            ["SELECT coalesce(got, amount) AS n, to_char(given_at, 'FMDD FMMonth YYYY') AS day, proof_name FROM allotments WHERE farmer_id = ? ORDER BY created_at DESC", '{n} plants[, handed over on {day}][, taken home by {proof_name}].'],
        ], function (string $id): void {
            DB::table('wishes')->where('farmer_id', $id)->where('state', 'open')->update(['state' => 'gone']);
            DB::table('allotments')->where('farmer_id', $id)->update(['proof_name' => null, 'sign' => null]);
        }, 'Your signature, and the name of who took your plants', 'How many plants went out', 'Bad seed must be followed to every field', 7);
        $data->waits('distribution', fn (string $id): ?string => DB::table('allotments')->where('farmer_id', $id)->where('state', 'set')->exists() ? 'Plants for this farmer are still on their way.' : null);
    }
}
