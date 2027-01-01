<?php

namespace Modules\Dashboards;

use App\Platform\Field\WardParts;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Counts one ward, or sends every ward its own small job. */
class CountWard implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(private readonly ?string $ward = null) {}

    public function uniqueId(): string
    {
        return $this->ward ?? 'all';
    }

    public function handle(ModuleManager $modules, WardParts $parts): void
    {
        if (! $modules->isOn('dashboards')) {
            return;
        }
        if ($this->ward === null) {
            Area::query()->where('level', 'ward')->whereNull('closed_at')->select('id')->lazyById(500)->each(fn (Area $one) => self::dispatch($one->id));

            return;
        }
        $ward = Area::find($this->ward);
        if ($ward !== null) {
            self::count($ward, $parts);
        }
    }

    /** @return array<string, int|float> */
    public static function count(Area $ward, WardParts $parts): array
    {
        $numbers = $parts->numbersOf($ward);
        [$state, $score] = Measures::judge($numbers);
        $json = (string) json_encode($numbers);
        DB::table('ward_state')->upsert(['area_id' => $ward->id, 'area_path' => $ward->path, 'state' => $state, 'score' => $score, 'numbers' => $json, 'counted_at' => now()], ['area_id'], ['area_path', 'state', 'score', 'numbers', 'counted_at']);
        DB::table('ward_weeks')->upsert(['area_id' => $ward->id, 'week' => today()->startOfWeek(Carbon::MONDAY)->toDateString(), 'score' => $score, 'numbers' => $json], ['area_id', 'week'], ['score', 'numbers']);

        return $numbers;
    }
}
