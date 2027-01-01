<?php

namespace Modules\Crops;

use App\Models\User;
use App\Platform\People\Area;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What the pages for managers hear about what grows. */
class WardNumbers
{
    private const WORDS = ['worms' => 'Worms', 'spots' => 'Spots', 'dry' => 'Dry plants', 'weeds' => 'Weeds', 'animals' => 'Animals eat the plants', 'other' => 'Something else', 'too-early' => 'Picked too early after a spray'];

    private const PICTURES = ['worms' => 'worm', 'spots' => 'spots', 'dry' => 'dry', 'weeds' => 'weeds', 'animals' => 'goat', 'too-early' => 'spray'];

    /** @return array<string, int> */
    public function numbers(Area $ward): array
    {
        $month = now()->subDays(30);
        // Who asked yesterday still has time, so this one is not counted as late.
        $asked = DB::table('crop_problems')->where('area_path', 'like', $ward->path.'%')->where('created_at', '>', $month)->whereRaw("(answered_at IS NOT NULL OR closed_at IS NOT NULL OR created_at < now() - interval '2 days')")
            ->selectRaw("count(*) AS asked, count(*) FILTER (WHERE least(answered_at, closed_at) <= created_at + interval '2 days') AS helped")->first();
        $kg = DB::table('ward_harvest')->where('area_id', $ward->id)->where('week', today()->startOfWeek(Carbon::MONDAY)->toDateString())->sum('kg');

        return ['asked_help' => (int) $asked?->asked, 'helped' => (int) $asked?->helped, 'harvest_week' => (int) round((float) $kg)];
    }

    /** @return list<array<string, mixed>> */
    public function waiting(User $me, Area $ward): array
    {
        $open = $this->open($ward)->join('farmers', 'farmers.id', '=', 'crop_problems.farmer_id')->orderBy('crop_problems.created_at')->limit(5)->get(['crop_problems.id', 'crop_problems.kind', 'crop_problems.created_at', 'farmers.name']);

        return [...array_values($open->map(fn (object $one): array => [
            'key' => $one->id, 'picture' => self::PICTURES[$one->kind] ?? 'call', 'tone' => now()->subDays(2)->gte($one->created_at) ? 'bad' : 'wait', 'title' => "{$one->name}: ".lcfirst(self::WORDS[$one->kind] ?? 'something else'),
            'text' => now()->subHour()->lt($one->created_at) ? 'New. Waits for an answer' : 'Waits for an answer for '.now()->diffForHumans($one->created_at, CarbonInterface::DIFF_ABSOLUTE), 'href' => '/hq/crops/problems',
        ])->all())];
    }

    /** @return array<string, string> Farmer id => what she needs help with */
    public function calls(Area $ward): array
    {
        return $this->open($ward)->orderByDesc('created_at')->limit(2000)->pluck('kind', 'farmer_id')->map(fn (string $kind): string => self::WORDS[$kind] ?? 'Something else')->all();
    }

    private function open(Area $ward): Builder
    {
        return DB::table('crop_problems')->where('crop_problems.area_path', 'like', $ward->path.'%')->whereNull('closed_at')->whereNull('answered_at');
    }

    /** @return array<string, array<string, float>> Product => week => kg, from next week on */
    public function comes(string $path, Carbon $to): array
    {
        $all = [];
        foreach (DB::table('ward_harvest')->where('area_path', 'like', $path.'%')->where('week', '>', today()->toDateString())->where('week', '<=', $to->toDateString())->groupBy('crop_id', 'week')->orderBy('week')->selectRaw('crop_id, week, sum(kg) AS kg')->get() as $one) {
            $all["crop:{$one->crop_id}"][$one->week] = (float) $one->kg;
        }

        return $all;
    }
}
