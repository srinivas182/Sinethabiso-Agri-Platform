<?php

namespace Modules\Livestock;

use App\Models\User;
use App\Platform\People\Access;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Farmers\Farmer;

/** What the field app sends and gets about animals. */
class PhoneAnimals
{
    public function __construct(private readonly Animals $animals, private readonly Access $access) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function do(string $about, User $me, array $data): array
    {
        $farmer = $this->farmer($me, $data['farmer'] ?? null);
        if ($farmer === null) {
            return $this->refused('This farmer is not in your ward any more.');
        }
        $id = Str::isUuid($data['id'] ?? null) ? $data['id'] : null;
        if (in_array($about, ['add', 'problem'], true) && $id === null) {
            return $this->refused('This phone needs a newer version of the app.');
        }
        $group = $about !== 'add' && Str::isUuid($data['group'] ?? null) ? Group::with(['kind', 'farmer'])->where('farmer_id', $farmer->id)->find($data['group']) : null;
        if ($about !== 'add' && $group === null) {
            return $this->refused('These animals are not there any more.');
        }
        [$clean, $wrong] = Answers::check($about, $data, $group);
        $wrong ??= $about === 'day' && $group !== null && $clean !== null ? Answers::wrong($group, $clean) : null;
        if ($clean === null || $wrong !== null) {
            return $this->refused((string) $wrong);
        }
        if ($group === null) {
            if (Group::whereKey($id)->exists()) {
                return $this->refused('This was sent before.');
            }
            $this->animals->add($me, $farmer, Kind::findOrFail($clean['animals']), ['id' => $id, 'name' => $clean['name'] ?? null, 'number' => (int) $clean['number'], 'weeks' => (int) ($clean['weeks'] ?? 0), 'day' => Answers::day($clean['day'])]);

            return ['status' => 'done'];
        }
        if ($about === 'problem' && Problem::whereKey($id)->exists()) {
            return $this->refused('This was sent before.');
        }
        match ($about) {
            'day' => $this->animals->day($me, $group, $clean['kind'], Answers::day($clean['day']), $clean),
            'medicine' => $this->animals->medicine($me, $group, $clean['kind'], Answers::day($clean['day']), $clean),
            'problem' => $this->animals->problem($me, $group, $clean['kind'], $clean['note'] ?? null, $id),
            'end' => $this->animals->end($me, $group, $clean['reason']),
            default => null,
        };

        return ['status' => 'done'];
    }

    /** @return (Closure(string): void)|null */
    public function photo(User $me, string $id): ?Closure
    {
        $problem = Problem::find($id);

        return $problem !== null && $this->farmer($me, $problem->farmer_id) !== null ? fn (string $path) => $this->animals->keepPhoto($problem, $path) : null;
    }

    /** @return array{string, Closure(): mixed} */
    public function news(User $me): array
    {
        $mark = DB::selectOne('SELECT (SELECT count(*) FROM animal_kinds WHERE published_at IS NOT NULL) AS a, (SELECT max(updated_at) FROM animal_kinds) AS b, (SELECT count(*) FROM medicines WHERE closed_at IS NULL) AS c, (SELECT max(updated_at) FROM medicines) AS d');
        $alarms = Alarm::query()->openIn($this->access->where($me, 'farmers.see'))->with('area')->orderByDesc('created_at')->limit(20)->get()
            ->map(fn (Alarm $one) => ['id' => $one->id, 'ward' => $one->area->name, 'about' => $one->about, 'farms' => $one->farms])->all();

        return [md5((string) json_encode([$mark, $alarms])), fn () => [
            'kinds' => Kind::query()->open()->orderBy('created_at')->orderBy('id')->get()->map(fn (Kind $one) => $one->toPage()),
            'medicines' => DB::table('medicines')->whereNull('closed_at')->orderBy('name')->limit(500)->get(['name', 'wait_eggs AS waitEggs', 'wait_meat AS waitMeat']),
            'alarms' => $alarms,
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
