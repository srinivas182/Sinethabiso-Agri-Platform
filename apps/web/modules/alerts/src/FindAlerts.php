<?php

namespace Modules\Alerts;

use App\Platform\Field\AlertParts;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\Roles;
use App\Platform\People\StandIn;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Once an hour: what is wrong now, and who hears it.
 *
 * One thing is one alert, however long it lasts. It goes to who leads that area. When nobody does, or when a bad thing
 * stays for two days, it also goes to the area above. When it is solved it disappears by itself.
 */
class FindAlerts implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 1800;

    public int $timeout = 600;

    /** After so many days a bad thing goes one level up. */
    private const UP_AFTER = 2;

    /** More of one kind than this become one line. */
    private const MOST = 5;

    private const MANY = [
        'animals' => ['Many animals die in %d wards.', '/hq/wards'], 'quiet' => ['Nobody wrote anything down in %d wards.', '/hq/wards'], 'goals' => ['%d areas miss their goals.', '/hq/today'],
        'plan' => ['%d plans will not be reached.', '/hq/today'], 'help' => ['Farmers in %d places wait too long for help.', '/hq/wards'], 'late' => ['Jobs are late in %d wards.', '/hq/jobs?show=late'],
        'report' => ['%d reports are missing.', '/hq/reports'], 'check' => ['%d messages wait for a yes.', '/hq/messages'], 'nursery' => ['%d things need you in the nurseries.', '/hq/nursery/stock'], 'money' => ['%d things about money need you.', '/hq/money'], 'yes' => ['%d things wait for your answer.', '/hq/yes'], 'market' => ['%d things need you at the market.', '/hq/market'], 'privacy' => ['%d things about privacy need you.', '/hq/privacy'], 'support' => ['%d people wait for a call.', '/hq/support'], 'partners' => ['%d computers of partners do not answer.', '/hq/integrations/partners'],
    ];

    public function handle(AlertParts $parts, Roles $roles, ModuleManager $modules): void
    {
        if (! $modules->isOn('alerts')) {
            return;
        }
        $drafts = [];
        foreach ($parts->all() as $one) {
            $drafts[$one['key']] = $one;
        }
        $leaders = $this->leaders($roles);
        $areas = DB::table('areas')->pluck('parent_id', 'id');
        $old = DB::table('alerts')->whereNull('gone_at')->where('tone', 'bad')->where('created_at', '<', now()->subDays(self::UP_AFTER))->distinct()->pluck('key')->flip();
        $rows = [];
        foreach ($drafts as $draft) {
            foreach ($this->people($draft, $leaders, $areas->all(), isset($old[$draft['key']])) as $person) {
                $rows[] = [$person, $draft];
            }
        }
        $rows = $this->few($rows);
        DB::transaction(function () use ($rows): void {
            DB::statement('CREATE TEMPORARY TABLE IF NOT EXISTS found_alerts (user_id uuid, key varchar(120), kind varchar(20), area_id uuid, tone varchar(4), picture varchar(30), title varchar(200), text varchar(200), href varchar(200)) ON COMMIT DROP');
            DB::table('found_alerts')->delete();
            foreach (array_chunk($rows, 1000) as $some) {
                DB::table('found_alerts')->insert(array_map(fn (array $one): array => [
                    'user_id' => $one[0], 'key' => $one[1]['key'], 'kind' => $one[1]['kind'], 'area_id' => $one[1]['area'], 'tone' => $one[1]['tone'], 'picture' => $one[1]['picture'],
                    'title' => mb_substr($one[1]['title'], 0, 200), 'text' => mb_substr($one[1]['text'], 0, 200), 'href' => $one[1]['href'],
                ], $some));
            }
            DB::statement('ANALYZE found_alerts');
            DB::update('UPDATE alerts SET gone_at = ? WHERE gone_at IS NULL AND NOT EXISTS (SELECT 1 FROM found_alerts f WHERE f.user_id = alerts.user_id AND f.key = alerts.key)', [now()]);
            // It went away and came back within a day: the same alert, and nobody is called twice.
            DB::update('UPDATE alerts SET gone_at = NULL FROM found_alerts f WHERE f.user_id = alerts.user_id AND f.key = alerts.key AND alerts.id = (SELECT id FROM alerts last WHERE last.user_id = f.user_id AND last.key = f.key ORDER BY last.created_at DESC LIMIT 1) AND alerts.gone_at > ?', [now()->subDay()]);
            DB::update('UPDATE alerts SET title = f.title, text = f.text, tone = f.tone, href = f.href FROM found_alerts f WHERE f.user_id = alerts.user_id AND f.key = alerts.key AND alerts.gone_at IS NULL AND (alerts.title, alerts.text, alerts.tone, alerts.href) IS DISTINCT FROM (f.title, f.text, f.tone, f.href)');
            DB::insert('INSERT INTO alerts (id, user_id, key, kind, area_id, tone, picture, title, text, href, created_at) SELECT gen_random_uuid(), user_id, key, kind, area_id, tone, picture, title, text, href, ?::timestamptz FROM found_alerts ON CONFLICT (user_id, key) WHERE gone_at IS NULL DO NOTHING', [now()]);
        });
        DB::table('alerts')->where('gone_at', '<', now()->subDays(90))->delete();
        TellPeople::dispatch('now');
    }

    /**
     * Who hears the same thing about many areas gets one line with a number.
     *
     * @param  list<array{string, array<string, mixed>}>  $rows
     * @return list<array{string, array<string, mixed>}>
     */
    private function few(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[$row[0].$row[1]['kind']][] = $row;
        }
        $all = [];
        foreach ($groups as $group) {
            $n = count($group);
            [$person, $first] = $group[0];
            $words = self::MANY[$first['kind']] ?? null;
            if ($n <= self::MOST || $words === null) {
                $all = [...$all, ...$group];

                continue;
            }
            $all[] = [$person, [...$first, 'key' => "many:{$first['kind']}", 'area' => null, 'title' => sprintf($words[0], $n), 'text' => 'Look who needs you first', 'href' => $words[1]]];
        }

        return $all;
    }

    /**
     * Area => right => who has a role right there. An owner without a role hears nothing.
     *
     * @return array<string, array<string, list<string>>>
     */
    private function leaders(Roles $roles): array
    {
        $rights = array_map(fn ($one): array => $one->abilities, $roles->all());
        $all = [];
        $stand = app(ModuleManager::class)->isOn('approvals') ? StandIn::query()->where('state', 'agreed')->where('from_on', '<=', today()->toDateString())->where('to_on', '>=', today()->toDateString())->get(['away_id', 'person_id'])->groupBy('away_id')->map->pluck('person_id')->all() : [];
        foreach (Assignment::query()->now()->where('role', '!=', 'farmer')->whereHas('user', fn ($query) => $query->whereNull('blocked_at'))->toBase()->get(['user_id', 'role', 'area_id']) as $one) {
            foreach (array_intersect($rights[$one->role] ?? [], ['reports.see', 'jobs.give', 'messages.write', 'farmers.write', 'nursery.plan', 'nursery.release', 'payments.prepare', 'payments.approve', 'costs.agree', 'accounts.manage', 'weights.correct', 'people.manage', 'market.write', 'integrations.manage', 'privacy.manage', 'support.help']) as $right) {
                $all[$one->area_id][$right][] = $one->user_id;
                foreach (in_array($right, Roles::PASS_ON, true) ? $stand[$one->user_id] ?? [] : [] as $person) {
                    $all[$one->area_id][$right][] = $person;
                }
            }
        }

        return $all;
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  array<string, array<string, list<string>>>  $leaders
     * @param  array<string, string|null>  $areas
     * @return list<string>
     */
    private function people(array $draft, array $leaders, array $areas, bool $up): array
    {
        if (($draft['for'] ?? null) !== null) {
            return [$draft['for']];
        }
        // Who only looks, like an auditor, gets no work. So a leader is somebody who may also give jobs.
        $right = $draft['right'] ?? 'jobs.give';
        $at = $draft['area'];
        $people = [];
        while ($at !== null) {
            $here = array_diff($leaders[$at][$right] ?? [], [$draft['not'] ?? null]);
            $people = [...$people, ...$here];
            if ($here !== [] && ! $up) {
                break;
            }
            if ($here !== []) {
                $up = false; // One level more, and not the whole line.
            }
            $at = ($draft['here'] ?? false) ? null : $areas[$at] ?? null;
        }

        return array_values(array_unique($people));
    }
}
