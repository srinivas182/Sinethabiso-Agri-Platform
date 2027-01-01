<?php

namespace Modules\Nursery;

use App\Models\User;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** What the field app sends and gets about nurseries. */
class PhoneNursery
{
    public function __construct(private readonly Work $work, private readonly Growing $growing, private readonly Access $access) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function do(string $about, User $me, array $data): array
    {
        [$clean, $wrong] = Answers::check($about, $data);
        if ($clean === null) {
            return $this->refused((string) $wrong);
        }
        if ($about === 'check' && (! Str::isUuid($data['id'] ?? null) || DB::table('batch_checks')->where('id', $data['id'])->exists())) {
            return $this->refused('This was sent before.');
        }
        try {
            $this->work->do($about, $me, [...$clean, 'id' => $data['id'] ?? null], $data[$about === 'water' ? 'at' : 'batch'] ?? null);
        } catch (Wrong $wrong) {
            return $this->refused($wrong->getMessage());
        }

        return ['status' => 'done'];
    }

    /** @return (Closure(string): void)|null */
    public function photo(User $me, string $id): ?Closure
    {
        return Str::isUuid($id) && DB::table('batch_checks')->where('id', $id)->where('by_id', $me->id)->exists() ? fn (string $path) => $this->growing->keepPhoto($id, $path) : null;
    }

    /** @return array{string, Closure(): mixed} */
    public function news(User $me): array
    {
        $write = $this->access->where($me, 'nursery.write');
        $release = $this->access->where($me, 'nursery.release');
        $paths = [...$write, ...$release];
        $nurseries = Nursery::query()->with('places')->whereRaw($paths === [] ? 'false' : 'true')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'nurseries.area_path'))->orderBy('name')->limit(20)->get();
        $ids = $nurseries->modelKeys();
        $batches = Batch::query()->open()->with('crop')->whereIn('nursery_id', $ids)->orderBy('sow_on')->orderBy('code')->limit(1000)->get();
        $value = $ids === [] ? null : [
            'write' => $write !== [], 'release' => $release !== [],
            'nurseries' => $nurseries->map(fn (Nursery $one): array => ['id' => $one->id, 'name' => $one->name])->all(),
            'places' => $nurseries->flatMap(fn (Nursery $one) => $one->places->map(fn (Place $place): array => $place->toPage()))->values()->all(),
            'batches' => $batches->map(fn (Batch $one): array => $one->toPage())->all(),
            'lots' => $write === [] ? [] : SeedLot::query()->with('crop')->whereIn('nursery_id', $ids)->whereNull('closed_at')->where('left', '>', 0)->orderBy('created_at')->limit(300)->get()->map(fn (SeedLot $one): array => $one->toPage())->all(),
            'sprays' => $write === [] ? [] : DB::table('sprays')->whereNull('closed_at')->orderBy('name')->limit(500)->get(['name', 'wait_days AS wait'])->all(),
        ];

        return [md5((string) json_encode($value)), fn () => $value];
    }

    /** @return array{status: string, message: string} */
    private function refused(string $message): array
    {
        return ['status' => 'refused', 'message' => $message];
    }
}
