<?php

namespace Modules\Distribution;

use Illuminate\Support\Facades\DB;
use Modules\Crops\Crop;
use Modules\Nursery\Way;

/** What can be given: plants that the nursery can grow, and goods like seed and feed. */
class Things
{
    /** @var array<string, array{key: string, name: string, picture: string, unit: string, step: int, months: list<int>}>|null */
    private ?array $all = null;

    /** @return array<string, array{key: string, name: string, picture: string, unit: string, step: int, months: list<int>}> */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }
        $all = [];
        $cells = Way::query()->pluck('cells', 'crop_id');
        foreach (Crop::query()->whereIn('id', $cells->keys())->orderBy('created_at')->orderBy('id')->get() as $crop) {
            $all["crop:{$crop->id}"] = ['key' => "crop:{$crop->id}", 'name' => $crop->name['en'], 'picture' => $crop->picture, 'unit' => 'plants', 'step' => $cells[$crop->id] === 1 ? 1 : 10, 'months' => $crop->months];
        }
        foreach (DB::table('goods')->whereNull('closed_at')->orderBy('name')->get() as $one) {
            $all["goods:{$one->id}"] = ['key' => "goods:{$one->id}", 'name' => $one->name, 'picture' => $one->picture, 'unit' => $one->unit, 'step' => 1, 'months' => []];
        }

        return $this->all = $all;
    }

    public function forget(): void
    {
        $this->all = null;
    }

    /** @return array{key: string, name: string, picture: string, unit: string, step: int, months: list<int>} */
    public function get(string $key): array
    {
        return $this->all()[$key] ?? ['key' => $key, 'name' => 'Something else', 'picture' => 'crate', 'unit' => 'pieces', 'step' => 1, 'months' => []];
    }

    /** @return array{string, string} crop or goods, and the id */
    public static function split(string $key): array
    {
        [$kind, $id] = [...explode(':', $key, 2), ''];

        return [$kind, $id];
    }
}
