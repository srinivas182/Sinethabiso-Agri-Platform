<?php

namespace Modules\Weighing;

use App\Models\User;
use App\Platform\Field\Produce;
use App\Platform\People\Access;
use App\Platform\People\Area;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Farmers\Farmer;

/** What the field app sends and gets about weighing. */
class PhoneScale
{
    public function __construct(private readonly Scale $scale, private readonly Access $access, private readonly Produce $produce) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function do(string $about, User $me, array $data, Carbon $at): array
    {
        $number = is_string($data['number'] ?? null) ? $data['number'] : '';
        [$clean, $wrong] = Answers::check($about, $data);
        if ($clean === null) {
            return $this->refused((string) $wrong);
        }
        try {
            if ($about === 'add') {
                $farmer = $this->farmer($me, $data['farmer'] ?? null);
                if ($farmer === null) {
                    return $this->refused('This farmer is not in your ward any more.');
                }
                $this->scale->weigh($me, $farmer, $clean, $at, $number);

                return ['status' => 'done'];
            }
            $slip = Weighing::numbered($number);
            $ability = $about === 'grade' ? ['weights.grade'] : ['weights.write', 'weights.correct'];
            if ($slip === null || ! $this->any($me, $ability, $slip->area)) {
                return $this->refused('This slip is not in your ward.');
            }
            $about === 'grade' ? $this->scale->grade($me, $slip, $clean['grade'], $clean['reason'] ?? null) : $this->scale->ask($me, $slip, $clean);
        } catch (Wrong $wrong) {
            return $this->refused($wrong->getMessage());
        }

        return ['status' => 'done'];
    }

    /** @return (Closure(string): void)|null */
    public function photo(User $me, string $number): ?Closure
    {
        $slip = Weighing::numbered($number);

        return $slip !== null && $slip->graded_by_id === $me->id ? fn (string $path) => $this->scale->keepPhoto($slip, $path) : null;
    }

    /** @return array{string, Closure(): mixed} */
    public function news(User $me): array
    {
        $writes = $this->access->where($me, 'weights.write');
        $grades = $this->access->where($me, 'weights.grade');
        $points = Point::query()->whereNull('closed_at')->where(fn ($query) => Area::below($query, $writes, 'weigh_points.area_path'))->orderBy('name')->limit(200)->get();
        $products = $writes === [] && $grades === [] ? [] : $this->produce->all();
        $value = [
            'weigh' => $writes !== [], 'grade' => $grades !== [], 'products' => $products,
            'points' => $points->map(fn (Point $one) => ['id' => $one->id, 'area' => $one->area_id, 'name' => $one->name])->all(),
            'queue' => $grades === [] ? [] : self::queue($me, $grades, 200)->map(fn (Weighing $one) => self::blind($one))->all(),
        ];

        return [md5((string) json_encode($value)), fn () => $value];
    }

    /**
     * What waits for a grade, the oldest first.
     *
     * @param  list<string>  $paths
     * @return Collection<int, Weighing>
     */
    public static function queue(User $me, array $paths, int $limit): Collection
    {
        return Weighing::query()->with('point')->whereNull('grade')->whereNull('cancelled_at')->where('by_id', '!=', $me->id)->where('weighed_on', '>=', today()->subDays(Scale::LOT_DAYS)->toDateString())
            ->where(fn ($query) => Area::below($query, $paths, 'weighings.area_path'))->orderBy('weighed_at')->orderBy('number')->limit($limit)->get();
    }

    /**
     * Without the farmer. A grade is for the food and not for the person.
     *
     * @return array<string, mixed>
     */
    public static function blind(Weighing $one): array
    {
        return ['number' => $one->number, 'name' => $one->name['en'], 'picture' => $one->picture, 'unit' => $one->unit, 'net' => (float) $one->net, 'crates' => count($one->crates), 'point' => $one->point?->name, 'at' => $one->weighed_at->toIso8601String()];
    }

    /** @param list<string> $abilities */
    private function any(User $me, array $abilities, Area $area): bool
    {
        foreach ($abilities as $one) {
            if ($this->access->may($me, $one, $area)) {
                return true;
            }
        }

        return false;
    }

    private function farmer(User $me, mixed $id): ?Farmer
    {
        $farmer = Str::isUuid($id) ? Farmer::with('area')->find($id) : null;
        if ($farmer?->merged_into !== null) {
            $farmer = Farmer::with('area')->find($farmer->merged_into);
        }

        return $farmer !== null && $this->access->may($me, 'weights.write', $farmer->area) ? $farmer : null;
    }

    /** @return array{status: string, message: string} */
    private function refused(string $message): array
    {
        return ['status' => 'refused', 'message' => $message];
    }
}
