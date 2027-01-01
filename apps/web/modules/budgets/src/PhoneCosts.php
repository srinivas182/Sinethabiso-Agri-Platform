<?php

namespace Modules\Budgets;

use App\Models\User;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Closure;
use Illuminate\Support\Str;

/** A receipt from the field: the photo is taken at once, and the paper may get lost. */
class PhoneCosts
{
    public function __construct(private readonly Costs $costs, private readonly Access $access) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function add(User $me, array $data): array
    {
        [$clean, $wrong] = Answers::check('cost', $data);
        if ($clean === null) {
            return $this->refused((string) $wrong);
        }
        $area = Area::find($clean['area']);
        if ($area === null || ! $this->access->may($me, 'costs.write', $area)) {
            return $this->refused('You do not work here any more.');
        }
        $id = Str::isUuid($data['id'] ?? null) ? $data['id'] : null;
        if ($id !== null && Cost::whereKey($id)->exists()) {
            return $this->refused('This was sent before.');
        }
        try {
            $this->costs->write($me, $area, [...$clean, 'cents' => (int) $clean['cents'], 'id' => $id]);
        } catch (Wrong $wrong) {
            return $this->refused($wrong->getMessage());
        }

        return ['status' => 'done'];
    }

    /** @return (Closure(string): void)|null */
    public function photo(User $me, string $id): ?Closure
    {
        $cost = Str::isUuid($id) ? Cost::where('by_id', $me->id)->find($id) : null;

        return $cost === null ? null : fn (string $path) => $this->costs->keepPhoto($cost, $path);
    }

    /** @return array{string, Closure(): mixed} */
    public function news(User $me): array
    {
        $paths = $this->access->where($me, 'costs.write');
        $value = $paths === [] ? null : [
            'alone' => $this->costs->alone(), 'areas' => Area::query()->whereIn('path', $paths)->whereNull('closed_at')->orderBy('name')->limit(50)->get()->map(fn (Area $one): array => ['id' => $one->id, 'name' => $one->name])->all(),
            'mine' => Cost::query()->where('by_id', $me->id)->with('area')->orderByDesc('created_at')->limit(20)->get()->map(fn (Cost $one): array => array_intersect_key($one->toPage(), array_flip(['id', 'kind', 'what', 'cents', 'day', 'state', 'why', 'photo'])))->all(),
        ];

        return [md5((string) json_encode($value)), fn () => $value];
    }

    /** @return array{status: string, message: string} */
    private function refused(string $message): array
    {
        return ['status' => 'refused', 'message' => $message];
    }
}
