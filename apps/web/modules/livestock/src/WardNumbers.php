<?php

namespace Modules\Livestock;

use App\Models\User;
use App\Platform\People\Area;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What the pages for managers hear about animals. */
class WardNumbers
{
    private const WORDS = ['cough' => 'Cough', 'droppings' => 'Bad droppings', 'tired' => 'Tired animals', 'few-eggs' => 'Few eggs', 'animals' => 'Wild animals', 'gasping' => 'Fish at the top', 'fish-spots' => 'Spots on fish', 'water' => 'Bad water', 'other' => 'Something else', 'deaths' => 'Too many animals died', 'too-early' => 'Sold too early after a medicine'];

    private const PICTURES = ['cough' => 'cough', 'droppings' => 'droppings', 'tired' => 'sick', 'few-eggs' => 'egg', 'animals' => 'dog', 'gasping' => 'gasping', 'fish-spots' => 'fish', 'water' => 'pond', 'deaths' => 'gone', 'too-early' => 'medicine'];

    /** @return array<string, int> */
    public function numbers(Area $ward): array
    {
        $month = now()->subDays(30);
        // Who asked yesterday still has time, so this one is not counted as late.
        $asked = DB::table('animal_problems')->where('area_path', 'like', $ward->path.'%')->where('created_at', '>', $month)->whereRaw("(answered_at IS NOT NULL OR closed_at IS NOT NULL OR created_at < now() - interval '2 days')")
            ->selectRaw("count(*) AS asked, count(*) FILTER (WHERE least(answered_at, closed_at) <= created_at + interval '2 days') AS helped")->first();
        $eggs = DB::table('ward_animals')->join('animal_kinds', 'animal_kinds.id', '=', 'ward_animals.kind_id')->where('type', 'eggs')->where('area_id', $ward->id)->where('week', today()->startOfWeek(Carbon::MONDAY)->toDateString())->sum('amount');

        return ['asked_help' => (int) $asked?->asked, 'helped' => (int) $asked?->helped, 'eggs_week' => (int) $eggs, 'alarms' => Alarm::query()->openIn([$ward->path])->count()];
    }

    /** @return list<array<string, mixed>> */
    public function waiting(User $me, Area $ward): array
    {
        $alarms = Alarm::query()->openIn([$ward->path])->get()->map(fn (Alarm $one): array => [
            'key' => $one->id, 'picture' => $one->about === 'fish' ? 'gasping' : 'gone', 'tone' => 'bad', 'title' => "Many {$one->about} die on {$one->farms} farms", 'text' => 'Call a vet, and close the alarm when it is over', 'href' => '/hq/animals',
        ])->all();
        $open = $this->open($ward)->join('farmers', 'farmers.id', '=', 'animal_problems.farmer_id')->orderBy('animal_problems.created_at')->limit(5)->get(['animal_problems.id', 'animal_problems.kind', 'animal_problems.created_at', 'farmers.name']);

        return [...array_values($alarms), ...array_values($open->map(fn (object $one): array => [
            'key' => $one->id, 'picture' => self::PICTURES[$one->kind] ?? 'call', 'tone' => now()->subDays(2)->gte($one->created_at) ? 'bad' : 'wait', 'title' => "{$one->name}: ".lcfirst(self::WORDS[$one->kind] ?? 'something else'),
            'text' => now()->subHour()->lt($one->created_at) ? 'New. Waits for an answer' : 'Waits for an answer for '.now()->diffForHumans($one->created_at, CarbonInterface::DIFF_ABSOLUTE), 'href' => '/hq/animals/problems',
        ])->all())];
    }

    /** @return array<string, string> Farmer id => what she needs help with */
    public function calls(Area $ward): array
    {
        return $this->open($ward)->orderByDesc('created_at')->limit(2000)->pluck('kind', 'farmer_id')->map(fn (string $kind): string => self::WORDS[$kind] ?? 'Something else')->all();
    }

    private function open(Area $ward): Builder
    {
        return DB::table('animal_problems')->where('animal_problems.area_path', 'like', $ward->path.'%')->whereNull('closed_at')->whereNull('answered_at');
    }

    /** @return array<string, array<string, float>> Product => week => eggs or kg, from next week on */
    public function comes(string $path, Carbon $to): array
    {
        $all = [];
        $rows = DB::table('ward_animals')->join('animal_kinds', 'animal_kinds.id', '=', 'ward_animals.kind_id')->where('ward_animals.area_path', 'like', $path.'%')->where('week', '>', today()->toDateString())->where('week', '<=', $to->toDateString())
            ->groupBy('kind_id', 'type', 'week')->orderBy('week')->selectRaw('kind_id, type, week, sum(amount) AS amount, sum(kg) AS kg')->get();
        foreach ($rows as $one) {
            $eggs = $one->type === 'eggs';
            $all[($eggs ? 'eggs:' : 'meat:').$one->kind_id][$one->week] = (float) ($eggs ? $one->amount : $one->kg);
        }

        return $all;
    }
}
