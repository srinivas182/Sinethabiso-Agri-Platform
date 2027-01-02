<?php

namespace Modules\Messages;

use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;

/** What this module knows about a farmer, in plain words, and what goes when the farmer wants to be forgotten. */
class MyData
{
    public static function add(PersonData $data): void
    {
        $data->add('messages', 'Messages to you', 'phone', ['message_lines', 'message_replies'], [
            ["SELECT to_char(l.day, 'FMDD FMMonth YYYY') AS day, m.texts->>'en' AS words FROM message_lines l JOIN messages m ON m.id = l.message_id WHERE l.farmer_id = ? ORDER BY l.day DESC", 'SMS on {day}: {words}'],
            ["SELECT to_char(created_at, 'FMDD FMMonth YYYY') AS day, words FROM message_replies WHERE farmer_id = ? ORDER BY created_at DESC", 'You answered on {day}: {words}'],
        ], function (string $id): void {
            DB::table('message_replies')->where('farmer_id', $id)->delete();
            DB::table('message_lines')->where('farmer_id', $id)->update(['phone_hash' => DB::raw('md5(id::text)')]);
        }, 'Your answers by SMS', 'That a message was sent', 'The bill of the SMS service');
    }
}
