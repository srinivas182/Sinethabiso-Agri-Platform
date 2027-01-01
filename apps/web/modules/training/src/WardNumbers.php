<?php

namespace Modules\Training;

use App\Models\User;
use App\Platform\People\Area;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** What the pages for managers hear about training. */
class WardNumbers
{
    /** @return array<string, int> */
    public function numbers(Area $ward): array
    {
        $trained = DB::table('farmers')->where('area_path', 'like', $ward->path.'%')->whereNull('left_at')->whereNull('merged_into')
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('farmer_lessons')->whereColumn('farmer_id', 'farmers.id')->whereRaw('(came_at IS NOT NULL OR passed_at IS NOT NULL)'))->count();

        return ['trained' => $trained, 'trainings' => $this->days($ward)->whereBetween('on_day', [today()->toDateString(), today()->addDays(6)->toDateString()])->count()];
    }

    /** @return list<array<string, mixed>> */
    public function waiting(User $me, Area $ward): array
    {
        $days = $this->days($ward)->whereNull('done_at')->where('on_day', '<=', today()->toDateString())->where('on_day', '>', today()->subDays(30)->toDateString())->orderBy('on_day')->limit(3)->get();

        return array_values($days->map(fn (TrainingDay $one): array => $one->on_day->isToday()
            ? ['key' => $one->id, 'picture' => 'star', 'tone' => 'good', 'title' => 'Training today'.($one->at_time === null ? '' : " at {$one->at_time}"), 'text' => $one->place, 'href' => "/hq/training/days/{$one->id}"]
            : ['key' => $one->id, 'picture' => 'star', 'tone' => 'wait', 'title' => 'Who came to the training?', 'text' => "{$one->place}, {$one->on_day->format('j F')}", 'href' => "/hq/training/days/{$one->id}"])->all());
    }

    /** @return Builder<TrainingDay> */
    private function days(Area $ward): Builder
    {
        return TrainingDay::query()->where('area_path', 'like', $ward->path.'%')->whereNull('cancelled_at');
    }
}
