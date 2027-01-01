<?php

namespace Modules\Training;

use App\Platform\People\Area;
use Illuminate\Support\Facades\DB;

/** Who still needs a lesson, as a number for each ward. */
class Needs
{
    public function count(Area $ward): void
    {
        DB::transaction(function () use ($ward): void {
            DB::table('ward_needs')->where('area_id', $ward->id)->delete();
            DB::insert(<<<'SQL'
                INSERT INTO ward_needs (area_id, lesson_id, area_path, farmers)
                SELECT ?::uuid, lessons.id, ?, count(*) FROM lessons JOIN farmers
                    ON farmers.area_path LIKE ? AND farmers.left_at IS NULL AND farmers.merged_into IS NULL
                    AND (lessons.farms = '[]'::jsonb OR jsonb_exists_any(farmers.farms, ARRAY(SELECT jsonb_array_elements_text(lessons.farms))))
                WHERE lessons.published_at IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM farmer_lessons WHERE farmer_lessons.farmer_id = farmers.id AND farmer_lessons.lesson_id = lessons.id
                    AND (came_at IS NOT NULL OR passed_at IS NOT NULL))
                GROUP BY lessons.id
                ON CONFLICT (area_id, lesson_id) DO UPDATE SET farmers = excluded.farmers
            SQL, [$ward->id, $ward->path, $ward->path.'%']);
        });
    }
}
