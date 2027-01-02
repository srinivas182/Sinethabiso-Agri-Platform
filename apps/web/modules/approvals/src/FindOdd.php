<?php

namespace Modules\Approvals;

use App\Platform\Field\OddParts;
use App\Platform\Modules\ModuleManager;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Each night: what is not usual. The same thing comes once, and what an auditor looked at stays closed. */
class FindOdd implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public int $timeout = 900;

    public function handle(OddParts $parts, ModuleManager $modules): void
    {
        if (! $modules->isOn('approvals')) {
            return;
        }
        $rows = [];
        foreach ($parts->all() as $one) {
            $rows[$one['key']] = [
                'id' => (string) Str::uuid7(), 'key' => $one['key'], 'picture' => $one['picture'], 'title' => mb_substr($one['title'], 0, 200), 'why' => mb_substr($one['why'], 0, 300), 'area_id' => $one['area'],
                'href' => $one['href'], 'kind' => $one['kind'] ?? null, 'about' => $one['about'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk(array_values($rows), 500) as $some) {
            // A number may have grown since yesterday. An answer stays.
            DB::table('odd_things')->upsert($some, ['key'], ['title', 'about', 'updated_at']);
        }
        DB::table('odd_things')->where('state', '!=', 'open')->where('updated_at', '<', now()->subYear())->delete();
    }

    /**
     * How people say yes. Somebody who reads does not agree to ten things in a minute.
     *
     * @return iterable<array<string, mixed>>
     */
    public static function habits(string $nation): iterable
    {
        $zone = (string) config('tshala.zone');
        $since = now()->subDays(2);
        $yes = "('cost.agreed', 'pay-way.agreed', 'weight.corrected', 'message.agreed', 'budget.agreed', 'price.agreed', 'move.agreed', 'pay-run.agreed')";
        foreach (DB::select("SELECT actor_id, actor_name, to_char(date_trunc('minute', happened_at AT TIME ZONE ?), 'YYYY-MM-DD HH24:MI') AS at, count(*) AS n FROM history_entries WHERE happened_at >= ? AND action IN {$yes} AND actor_id IS NOT NULL GROUP BY 1, 2, 3 HAVING count(*) >= 10 ORDER BY n DESC LIMIT 50", [$zone, $since]) as $one) {
            yield ['key' => "fast:{$one->actor_id}:".substr($one->at, 0, 10), 'picture' => 'phone', 'area' => $nation, 'href' => null,
                'title' => "{$one->actor_name} said yes {$one->n} times in one minute, on ".Carbon::parse($one->at)->isoFormat('D MMMM [at] HH:mm').'.', 'why' => 'Small things can go fast. But nobody can look at ten photos in a minute.'];
        }
        foreach (DB::select("SELECT actor_id, actor_name, to_char(happened_at AT TIME ZONE ?, 'YYYY-MM-DD') AS day, count(*) AS n FROM history_entries WHERE happened_at >= ? AND action IN ('price.agreed', 'move.agreed', 'pay-run.agreed', 'pay-way.agreed') AND actor_id IS NOT NULL AND (extract(hour FROM happened_at AT TIME ZONE ?) >= 22 OR extract(hour FROM happened_at AT TIME ZONE ?) < 5) GROUP BY 1, 2, 3 ORDER BY n DESC LIMIT 50", [$zone, $since, $zone, $zone]) as $one) {
            yield ['key' => "night:{$one->actor_id}:{$one->day}", 'picture' => 'phone', 'area' => $nation, 'href' => null,
                'title' => "{$one->actor_name} decided about money in the night of ".Carbon::parse($one->day)->isoFormat('D MMMM').'.', 'why' => 'Some people work late. Somebody else with the phone of this person does it too.'];
        }
    }
}
