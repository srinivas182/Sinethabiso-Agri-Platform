<?php

namespace Modules\Crops;

use App\Models\User;
use App\Platform\People\Access;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Farmers\Farmer;

/** What the field app sends and gets about farms. */
class PhoneFarm
{
    public function __construct(private readonly Farm $farm, private readonly Access $access) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function do(string $about, User $me, array $data, Carbon $at): array
    {
        $farmer = $this->farmer($me, $data['farmer'] ?? null);
        if ($farmer === null) {
            return $this->refused('This farmer is not in your ward any more.');
        }
        [$clean, $wrong] = Answers::check($about, $data);
        if ($clean === null) {
            return $this->refused((string) $wrong);
        }
        $id = Str::isUuid($data['id'] ?? null) ? $data['id'] : null;
        if (in_array($about, ['plot', 'planting', 'problem'], true) && $id === null) {
            return $this->refused('This phone needs a newer version of the app.');
        }
        if ($about === 'plot') {
            if (Plot::whereKey($id)->exists()) {
                return $this->refused('This plot was sent before.');
            }
            $this->farm->addPlot($me, $farmer, [...$clean, 'id' => $id]);

            return ['status' => 'done'];
        }
        if ($about === 'planting') {
            if (Planting::whereKey($id)->exists()) {
                return $this->refused('This planting was sent before.');
            }
            $plot = isset($clean['plot']) ? Plot::where('farmer_id', $farmer->id)->find($clean['plot']) : null;
            $this->farm->plant($me, $farmer, Crop::findOrFail($clean['crop']), ['id' => $id, 'plot_id' => $plot?->id, 'variety' => $clean['variety'] ?? null, 'planted_on' => Answers::day($clean['day'])->toDateString(), 'plants' => $clean['plants'] ?? null]);

            return ['status' => 'done'];
        }
        $planting = Str::isUuid($data['planting'] ?? null) ? Planting::with(['crop', 'farmer'])->where('farmer_id', $farmer->id)->find($data['planting']) : null;
        if ($planting === null) {
            return $this->refused('This planting is not there any more.');
        }
        if ($about === 'problem' && Problem::whereKey($id)->exists()) {
            return $this->refused('This was sent before.');
        }
        match ($about) {
            'care' => $this->farm->care($me, $planting, $clean['kind'], Answers::day($clean['day']), ['spray' => $clean['spray'] ?? null, 'wait' => isset($clean['wait']) ? (int) $clean['wait'] : null]),
            'harvest' => $this->farm->harvest($me, $planting, (float) $clean['kg'], Answers::day($clean['day'])),
            'problem' => $this->farm->problem($me, $planting, $clean['kind'], $clean['note'] ?? null, $id),
            'end' => $this->farm->end($me, $planting, $clean['reason']),
            default => null,
        };

        return ['status' => 'done'];
    }

    /** @return (Closure(string): void)|null */
    public function photo(User $me, string $id): ?Closure
    {
        $problem = Problem::find($id);

        return $problem !== null && $this->farmer($me, $problem->farmer_id) !== null ? fn (string $path) => $this->farm->keepPhoto($problem, $path) : null;
    }

    /** @return array{string, Closure(): mixed} */
    public function crops(User $me): array
    {
        $mark = DB::selectOne('SELECT (SELECT count(*) FROM crops WHERE published_at IS NOT NULL) AS a, (SELECT max(updated_at) FROM crops) AS b, (SELECT count(*) FROM sprays WHERE closed_at IS NULL) AS c, (SELECT max(updated_at) FROM sprays) AS d');

        return [md5(json_encode($mark) ?: ''), fn () => [
            'crops' => Crop::query()->open()->orderBy('created_at')->orderBy('id')->get()->map(fn (Crop $one) => $one->toPage()),
            'sprays' => DB::table('sprays')->whereNull('closed_at')->orderBy('name')->limit(500)->get(['name', 'wait_days AS wait']),
        ]];
    }

    private function farmer(User $me, mixed $id): ?Farmer
    {
        $farmer = Str::isUuid($id) ? Farmer::with('area')->find($id) : null;
        if ($farmer?->merged_into !== null) {
            $farmer = Farmer::with('area')->find($farmer->merged_into);
        }

        return $farmer !== null && $this->access->may($me, 'farmers.write', $farmer->area) ? $farmer : null;
    }

    /** @return array{status: string, message: string} */
    private function refused(string $message): array
    {
        return ['status' => 'refused', 'message' => $message];
    }
}
