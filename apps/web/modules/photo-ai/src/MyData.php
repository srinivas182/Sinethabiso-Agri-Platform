<?php

namespace Modules\PhotoAi;

use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;

/** What this module knows about a farmer, in plain words, and what goes when the farmer wants to be forgotten. */
class MyData
{
    public static function add(PersonData $data): void
    {
        $data->add('photo-ai', 'Photos for the plant AI', 'lens', ['photo_looks'], [
            ["SELECT to_char(created_at, 'FMDD FMMonth YYYY') AS day, service FROM photo_looks WHERE farmer_id = ? ORDER BY created_at DESC", 'A photo of a plant was looked at on {day} by {service}. No name went with it.'],
        ], function (string $id): void {
            // One that is still at the service is erased there first, by its own nightly work.
            DB::table('photo_looks')->where('farmer_id', $id)->whereNull('token')->delete();
        }, 'The answers about your photos');
    }
}
