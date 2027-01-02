<?php

namespace Modules\Training;

use App\Platform\Privacy\PersonData;
use Illuminate\Support\Facades\DB;

/** What this module knows about a farmer, in plain words, and what goes when the farmer wants to be forgotten. */
class MyData
{
    public static function add(PersonData $data): void
    {
        $data->add('training', 'What you learned', 'star', ['training_guests', 'farmer_lessons'], [
            ["SELECT l.title->>'en' AS lesson, to_char(x.came_at, 'FMDD FMMonth YYYY') AS came, to_char(x.passed_at, 'FMDD FMMonth YYYY') AS passed, x.certificate FROM farmer_lessons x JOIN lessons l ON l.id = x.lesson_id WHERE x.farmer_id = ? ORDER BY x.created_at DESC", 'Lesson: {lesson}.[ You came on {came}.][ You passed on {passed}.][ Certificate {certificate}.]'],
        ], function (string $id): void {
            DB::table('farmer_lessons')->where('farmer_id', $id)->update(['certificate' => null]);
        }, 'Your certificates', 'How many people heard a lesson', 'To count, without your name');
    }
}
