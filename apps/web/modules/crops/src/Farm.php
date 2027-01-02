<?php

namespace Modules\Crops;

use App\Models\User;
use App\Platform\History\History;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Farmers\Farmer;
use Modules\Farmers\Purpose;

/** Everything that changes what grows on a farm. */
class Farm
{
    public const CARE = ['water', 'feed', 'weed', 'prune', 'spray'];

    public function __construct(private readonly History $history) {}

    /** @param array{id?: string, name: string, m2?: int|null, shape?: list<array{float, float}>|null} $data */
    public function addPlot(User $by, Farmer $farmer, array $data): Plot
    {
        return DB::transaction(function () use ($by, $farmer, $data): Plot {
            $corners = $data['shape'] ?? null;
            $plot = Plot::create([
                ...(isset($data['id']) ? ['id' => $data['id']] : []), 'farmer_id' => $farmer->id, 'name' => $data['name'],
                'm2' => $corners !== null ? Plot::size($corners) : ($data['m2'] ?? null),
                // The size is a fact about the land. Where it lies is only kept with a yes.
                'shape' => $farmer->said(Purpose::Place) === true ? $corners : null,
            ]);
            $this->note('plot.added', $by, $farmer, ['plot' => $plot->name]);

            return $plot;
        });
    }

    public function closePlot(User $by, Farmer $farmer, Plot $plot): void
    {
        DB::transaction(function () use ($by, $farmer, $plot): void {
            $plot->update(['closed_at' => now()]);
            $this->note('plot.closed', $by, $farmer, ['plot' => $plot->name]);
        });
    }

    /** @param array{id?: string, plot_id?: string|null, variety?: string|null, planted_on: string, plants?: int|null} $data */
    public function plant(User $by, Farmer $farmer, Crop $crop, array $data): Planting
    {
        return DB::transaction(function () use ($by, $farmer, $crop, $data): Planting {
            $planting = Planting::create([...$data, 'farmer_id' => $farmer->id, 'crop_id' => $crop->id, 'area_path' => $farmer->area_path]);
            $this->note('planting.added', $by, $farmer, ['crop' => $crop->name['en'], 'plants' => $planting->plants]);

            return $planting;
        });
    }

    /** @param array{plants?: int|null, lost?: int} $data */
    public function change(User $by, Planting $planting, array $data): void
    {
        $planting->fill($data);
        if (! $planting->isDirty()) {
            return;
        }
        DB::transaction(function () use ($by, $planting, $data): void {
            $planting->save();
            $this->note('planting.changed', $by, $planting->farmer, ['crop' => $planting->crop->name['en'], ...$data]);
        });
    }

    public function end(User $by, Planting $planting, string $reason): void
    {
        DB::transaction(function () use ($by, $planting, $reason): void {
            $planting->update(['ended_on' => today(), 'end_reason' => $reason]);
            Problem::where('planting_id', $planting->id)->whereNull('closed_at')->update(['closed_at' => now()]);
            $this->note('planting.ended', $by, $planting->farmer, ['crop' => $planting->crop->name['en'], 'why' => $reason]);
        });
    }

    /** @param array{id?: string, spray?: string|null, wait?: int|null} $more */
    public function care(User $by, Planting $planting, string $kind, Carbon $day, array $more = []): void
    {
        DB::transaction(function () use ($by, $planting, $kind, $day, $more): void {
            $spray = $kind === 'spray';
            $this->write($by, $planting, $kind, $day, $more['id'] ?? null, ['spray' => $spray ? $more['spray'] ?? null : null, 'wait_days' => $spray ? $more['wait'] ?? 0 : null]);
            if ($spray) {
                $until = $day->copy()->addDays((int) ($more['wait'] ?? 0));
                // A short wait never ends a longer one.
                if ($planting->safe_on === null || $until->gt($planting->safe_on)) {
                    $planting->update(['safe_on' => $until]);
                }
            }
            $this->note('crop.cared', $by, $planting->farmer, ['crop' => $planting->crop->name['en'], 'job' => $kind]);
        });
    }

    /** Picked too early is written down and shown to the office. Refusing it would only hide it. */
    public function harvest(User $by, Planting $planting, float $kg, Carbon $day, ?string $id = null): bool
    {
        return DB::transaction(function () use ($by, $planting, $kg, $day, $id): bool {
            $planting = Planting::with(['crop', 'farmer'])->whereKey($planting->id)->lockForUpdate()->firstOrFail();
            $early = $planting->safe_on !== null && $day->lt($planting->safe_on);
            $this->write($by, $planting, 'harvest', $day, $id, ['kg' => $kg, 'too_early' => $early]);
            $from = Growth::window($planting->crop, $planting->planted_on, $day)[0] ?? null;
            $same = ! $planting->crop->isTree() || ($from !== null && $planting->season_from?->equalTo($from));
            $planting->update(['season_kg' => $same ? (float) $planting->season_kg + $kg : $kg, 'season_from' => $from]);
            if ($early) {
                $this->problem($by, $planting, Problem::TOO_EARLY, null);
            }
            $this->note('crop.harvested', $by, $planting->farmer, ['crop' => $planting->crop->name['en'], 'kg' => $kg, ...($early ? ['too early' => true] : [])]);

            return $early;
        });
    }

    public function problem(User $by, Planting $planting, string $kind, ?string $note, ?string $id = null, ?string $photo = null): Problem
    {
        return DB::transaction(function () use ($by, $planting, $kind, $note, $id, $photo): Problem {
            $problem = Problem::create([
                ...($id === null ? [] : ['id' => $id]), 'farmer_id' => $planting->farmer_id, 'planting_id' => $planting->id, 'area_path' => $planting->area_path,
                'kind' => $kind, 'note' => $note, 'photo_path' => $photo,
            ]);
            $this->note('crop.problem', $by, $planting->farmer, ['crop' => $planting->crop->name['en'], 'problem' => $kind]);

            return $problem;
        });
    }

    public function keepPhoto(Problem $problem, string $path): void
    {
        $old = $problem->photo_path;
        $problem->update(['photo_path' => $path]);
        $this->heard($problem->farmer_id);
        if ($old !== null) {
            Storage::delete($old);
        }
        event(new PhotoKept($problem));
    }

    public function answer(User $by, Problem $problem, string $answer, bool $solved): void
    {
        DB::transaction(function () use ($by, $problem, $answer, $solved): void {
            $problem->update(['answer' => $answer, 'answered_by' => $by->name, 'answered_at' => now(), 'closed_at' => $solved ? now() : null]);
            $this->note('crop.answered', $by, $problem->farmer, ['problem' => $problem->kind, 'solved' => $solved]);
        });
    }

    /**
     * What can come to the scale, and what must wait because of a spray. Also from a planting that is finished.
     *
     * @param  list<string>  $farmers
     * @return array<string, array<string, array{until: string, why: string}|null>>
     */
    public function toSell(array $farmers, Carbon $day): array
    {
        $all = [];
        $rows = DB::table('plantings')->whereIn('farmer_id', $farmers)->where(fn ($query) => $query->whereNull('ended_on')->orWhere('safe_on', '>', $day->toDateString()))
            ->groupBy('farmer_id', 'crop_id')->selectRaw('farmer_id, crop_id, max(safe_on) AS safe')->get();
        foreach ($rows as $one) {
            $all[$one->farmer_id]["crop:{$one->crop_id}"] = $one->safe !== null && $one->safe > $day->toDateString() ? ['until' => $one->safe, 'why' => 'spray'] : null;
        }

        return $all;
    }

    /** What the double grows belongs to the same person. */
    public function move(Farmer $from, Farmer $to): void
    {
        foreach (['plots', 'plantings', 'crop_diary', 'crop_problems'] as $table) {
            DB::table($table)->where('farmer_id', $from->id)->update(['farmer_id' => $to->id, ...(in_array($table, ['plantings', 'crop_problems'], true) ? ['area_path' => $to->area_path] : [])]);
        }
    }

    /**
     * The whole farm of each farmer, in six queries for any number of farmers.
     *
     * @param  list<string>  $farmers
     * @return array<string, array{plots: array<int, array<string, mixed>>, plantings: array<int, array<string, mixed>>}>
     */
    public function of(array $farmers, int $diary = 5): array
    {
        $plots = Plot::whereIn('farmer_id', $farmers)->whereNull('closed_at')->orderBy('created_at')->orderBy('id')->get()->groupBy('farmer_id');
        $plantings = Planting::with('crop')->whereIn('farmer_id', $farmers)->whereNull('ended_on')->orderBy('planted_on')->orderBy('id')->get();
        $ids = $plantings->modelKeys();
        $entries = $ids === [] ? collect() : collect(DB::select(
            'SELECT * FROM (SELECT planting_id, kind, on_day, kg, spray, too_early, by_name, row_number() OVER (PARTITION BY planting_id ORDER BY on_day DESC, created_at DESC) AS n FROM crop_diary WHERE planting_id = ANY(?::uuid[])) last_ones WHERE n <= ?',
            ['{'.implode(',', $ids).'}', $diary],
        ))->groupBy('planting_id');
        $problems = Problem::whereIn('planting_id', $ids)->where(fn ($query) => $query->whereNull('closed_at')->orWhere('closed_at', '>', now()->subDays(14)))->orderByDesc('created_at')->get()->groupBy('planting_id');
        $grown = $plantings->groupBy('farmer_id');

        $farms = [];
        foreach ($farmers as $id) {
            if (! isset($plots[$id]) && ! isset($grown[$id])) {
                continue;
            }
            $growing = [];
            foreach ($grown[$id] ?? [] as $one) {
                $growing[] = [
                    ...$this->small($one),
                    'diary' => ($entries[$one->id] ?? collect())->map(fn (object $row) => ['kind' => $row->kind, 'day' => $row->on_day, 'kg' => $row->kg === null ? null : (float) $row->kg, 'spray' => $row->spray, 'early' => $row->too_early, 'by' => $row->by_name])->values()->all(),
                    'problems' => ($problems[$one->id] ?? collect())->map(fn (Problem $row) => ['id' => $row->id, 'kind' => $row->kind, 'note' => $row->note, 'photo' => $row->photo_path !== null, 'answer' => $row->answer, 'by' => $row->answered_by, 'open' => $row->closed_at === null])->values()->all(),
                ];
            }
            $farms[$id] = ['plots' => ($plots[$id] ?? collect())->map(fn (Plot $one) => $one->toPage())->values()->all(), 'plantings' => $growing];
        }

        return $farms;
    }

    /**
     * What a farmer hears who asks about the fields: which harvest comes next. A spray that is not over yet comes first.
     *
     * @return list<array{picture: string, key: string, blanks: array<string, string>}>
     */
    public function told(string $farmer, string $language): array
    {
        $lines = [];
        foreach (Planting::query()->where('farmer_id', $farmer)->whereNull('ended_on')->with('crop')->orderBy('planted_on')->limit(20)->get() as $one) {
            $small = $this->small($one);
            $wait = $small['safe'] !== null;
            $day = $wait ? $small['safe'] : $small['first'];
            if ($day !== null && ($wait || Carbon::parse($small['last'])->gte(today()))) {
                $lines[] = [$day, ['picture' => $one->crop->picture, 'key' => match (true) {
                    $wait => 'farmer.ask.wait-spray',
                    Carbon::parse($day)->lte(today()) => 'farmer.ask.harvest-now',
                    default => 'farmer.ask.harvest',
                }, 'blanks' => ['name' => $one->crop->name[$language] ?? $one->crop->name['en'], 'day' => Carbon::parse($day)->locale($language)->isoFormat('D MMMM')]]];
            }
        }
        usort($lines, fn (array $one, array $other): int => [$one[1]['key'] !== 'farmer.ask.wait-spray', $one[0]] <=> [$other[1]['key'] !== 'farmer.ask.wait-spray', $other[0]]);

        return array_slice(array_column($lines, 1), 0, 3);
    }

    /** @return array<string, mixed> */
    public function small(Planting $one): array
    {
        $window = Growth::window($one->crop, $one->planted_on, today());
        $expected = $window === null ? null : Growth::expected($one->crop, $one->plants, $one->lost, $one->planted_on, $window[0]);
        $kg = ! $one->crop->isTree() || ($window !== null && $one->season_from?->equalTo($window[0])) ? (float) $one->season_kg : 0.0;

        return [
            'id' => $one->id, 'plot' => $one->plot_id, 'crop' => $one->crop_id, 'variety' => $one->variety, 'day' => $one->planted_on->toDateString(), 'plants' => $one->plants, 'lost' => $one->lost,
            'kg' => $kg, 'expected' => $expected, 'first' => $window === null ? null : $window[0]->toDateString(), 'last' => $window === null ? null : $window[1]->toDateString(),
            'safe' => $one->safe_on !== null && $one->safe_on->gt(today()) ? $one->safe_on->toDateString() : null,
        ];
    }

    /** @param array<string, mixed> $more */
    private function write(User $by, Planting $planting, string $kind, Carbon $day, ?string $id, array $more): void
    {
        DB::table('crop_diary')->insert(['id' => $id ?? (string) Str::uuid7(), 'planting_id' => $planting->id, 'farmer_id' => $planting->farmer_id, 'kind' => $kind, 'on_day' => $day->toDateString(), 'by_id' => $by->id, 'by_name' => $by->name, ...$more]);
    }

    /** @param array<string, mixed> $after */
    private function note(string $action, User $by, Farmer $farmer, array $after): void
    {
        $this->history->record($action, 'farmer', $farmer->id, $farmer->number, after: $after, actor: $by);
        $this->heard($farmer->id);
        CountHarvest::dispatch($farmer->area_id)->delay(20)->afterCommit();
    }

    /** The phones of this ward hear about it with the farmer. Quietly: the farmer herself did not change. */
    private function heard(string $farmer): void
    {
        DB::table('farmers')->where('id', $farmer)->update(['updated_at' => now()]);
    }
}
