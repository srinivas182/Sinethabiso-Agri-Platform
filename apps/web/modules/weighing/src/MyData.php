<?php

namespace Modules\Weighing;

use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;

/** What this module knows about a farmer, in plain words, and what goes when the farmer wants to be forgotten. */
class MyData
{
    public static function add(PersonData $data): void
    {
        $data->add('weighing', 'What was weighed', 'scale', ['weighings'], [
            ["SELECT name->>'en' AS food, net::float, unit, grade, number, to_char(weighed_on, 'FMDD FMMonth YYYY') AS day FROM weighings WHERE farmer_id = ? ORDER BY weighed_on DESC", '{food}, {net} {unit} on {day}[, grade {grade}]. Slip {number}.'],
        ], function (string $id): void {}, null, 'Your slips, without your name', 'The money and the safety of the food hang on them', 7);
        $data->waits('weighing', fn (string $id): ?string => DB::table('weighings')->where('farmer_id', $id)->where('weighed_on', '>', today()->subDays(7)->toDateString())->whereNull('grade')->whereNull('cancelled_at')->exists() ? 'Food of this farmer still waits for a grade.' : null);
    }
}
