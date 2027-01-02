<?php

namespace Modules\Farmers;

use App\Models\User;
use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** What this module knows about a farmer, in plain words, and what goes when the farmer wants to be forgotten. */
class MyData
{
    public static function add(PersonData $data): void
    {
        $data->add('farmer', 'Who you are', 'house', ['farmers', 'farmer_consents', 'farmer_documents'], [
            ["SELECT f.name, f.number, f.phone, f.language, f.born, f.sex, f.adults, f.children, a.name AS ward, to_char(f.created_at, 'FMDD FMMonth YYYY') AS day, CASE WHEN f.id_number IS NULL THEN NULL ELSE 'yes' END AS id, CASE WHEN f.photo_path IS NULL THEN 'no' ELSE 'yes' END AS photo, CASE WHEN f.latitude IS NULL THEN 'no' ELSE f.latitude || ', ' || f.longitude END AS place FROM farmers f JOIN areas a ON a.id = f.area_id WHERE f.id = ?",
                'Name: {name}. Card number: {number}. Ward: {ward}. Here since {day}.[ Phone: {phone}.][ Born: {born}.][ Sex: {sex}.][ Adults at home: {adults}.][ Children at home: {children}.][ We know your ID number, and keep it locked.] Photo of you: {photo}. Place of your farm: {place}.'],
            ["SELECT CASE purpose WHEN 'photo' THEN 'a photo of you' WHEN 'place' THEN 'the place of your farm' WHEN 'messages' THEN 'messages' ELSE 'sharing with partners' END AS purpose, CASE WHEN answer THEN 'yes' ELSE 'no' END AS answer, to_char(answered_at, 'FMDD FMMonth YYYY') AS day FROM farmer_consents WHERE farmer_id = ? ORDER BY answered_at DESC", 'You said {answer} to {purpose} on {day}.'],
            ["SELECT kind, to_char(created_at, 'FMDD FMMonth YYYY') AS day FROM farmer_documents WHERE farmer_id = ? ORDER BY created_at DESC", 'A paper: {kind}, from {day}.'],
        ], function (string $id): void {
            $files = [DB::table('farmers')->where('id', $id)->value('photo_path'), ...DB::table('farmer_documents')->where('farmer_id', $id)->pluck('path')->all()];
            DB::table('farmer_documents')->where('farmer_id', $id)->delete();
            $user = DB::table('farmers')->where('id', $id)->value('user_id');
            DB::table('farmers')->where('id', $id)->update([
                'name' => Farmer::FORGOTTEN, 'number' => 'X'.strtoupper(Str::random(11)), 'user_id' => null, 'phone' => null, 'id_number' => null, 'id_hash' => null, 'born' => null, 'sex' => null, 'adults' => null, 'children' => null,
                'photo_path' => null, 'latitude' => null, 'longitude' => null, 'answers' => '{}', 'face' => 0, 'left_at' => now(), 'updated_at' => now(),
            ]);
            // The account of somebody who works here stays.
            User::whereKey($user)->where('is_staff', false)->where('is_owner', false)->delete();
            DB::afterCommit(fn () => Storage::delete(array_values(array_filter($files))));
        }, 'Your name, phone, ID number, photo, place, family and papers, and your account', 'That you said yes or no, without your name', 'To prove that we asked', 7);
    }
}
