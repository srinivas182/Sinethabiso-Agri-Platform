<?php

namespace App\Platform\Start;

use App\Models\User;
use App\Platform\Brand\Brand;
use App\Platform\Care\Care;
use App\Platform\History\History;
use App\Platform\Integrations\Connection;
use App\Platform\Modules\ModuleManager;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\People;
use App\Platform\People\Roles;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;

/** From an empty platform to one that fits the customer, in six small steps. Each can be skipped, and done again later. */
class Setup
{
    public const STEPS = ['look', 'areas', 'people', 'modules', 'languages', 'contact'];

    /** Three looks that are easy to read. The page Brand has all colours and the logo. */
    public const LOOKS = ['green' => ['#12804A', '#0B3B29'], 'blue' => ['#1B6ECB', '#12304F'], 'berry' => ['#98307A', '#3A1230']];

    /** What a customer starts with. Each one holds the one before. */
    public const PACKAGES = [
        'farm' => ['Farms', 'Farmers, lessons, crops, animals, the field app and the scale', ['landing', 'farmers', 'field-app', 'training', 'crops', 'livestock', 'weighing', 'visits', 'dashboards', 'messages', 'alerts', 'privacy', 'support', 'pilot', 'change-history']],
        'nursery' => ['Farms and nursery', 'And seedlings, from the seed to the field', ['nursery', 'distribution']],
        'money' => ['Farms, nursery and money', 'And paying farmers, costs, budgets and two people for each yes', ['payments', 'budgets', 'approvals']],
        'all' => ['Everything', 'And the market, results for funders and the helper', ['market', 'partners', 'funders', 'ai-helper', 'photo-ai']],
    ];

    public const LEADERS = ['national-executive', 'programme-administrator', 'finance-manager', 'payment-approver', 'privacy-officer', 'support-agent'];

    /**
     * What no program can see. A person looks, and signs with the own name who did it.
     * key => [name, text, who can do it, only with this module]
     */
    public const CHECKS = [
        'outside' => ['Safety, tried from outside', 'Somebody who did not build it tries to break in', 'an expert', null],
        'bad-day' => ['A bad day, practised', 'Print the page "A bad day", and play one of them with the team', 'you', null],
        'phones' => ['The phones of your people', 'The cheapest one works a whole day in the field', 'you', 'field-app'],
        'contracts' => ['Contracts', 'With us, with the payment service and with partners', 'a lawyer', null],
        'tax' => ['Money and tax', 'How farmers, buyers and costs are booked, and how long papers stay', 'an accountant', 'payments'],
        'speaker' => ['The words in each language', 'A person who speaks it reads them aloud to a farmer', 'a speaker', null],
    ];

    public function __construct(private readonly Settings $settings, private readonly Brand $brand, private readonly ModuleManager $modules, private readonly ModuleRegistry $registry, private readonly History $history, private readonly Roles $roles, private readonly People $people, private readonly StartParts $parts, private readonly Care $care) {}

    /** @return list<string> Steps that are done or skipped */
    public function passed(): array
    {
        return array_values(array_intersect(self::STEPS, (array) $this->settings->get('start.passed', [])));
    }

    public function next(): ?string
    {
        return array_values(array_diff(self::STEPS, $this->passed()))[0] ?? null;
    }

    public function pass(string $step): void
    {
        $this->settings->put('start.passed', array_values(array_unique([...$this->passed(), $step])));
    }

    public function look(string $name, string $look): void
    {
        $before = $this->brand->get();
        $after = [...$before, 'name' => $name, 'main' => self::LOOKS[$look][0], 'menu' => self::LOOKS[$look][1]];
        DB::transaction(function () use ($before, $after): void {
            $this->history->record('brand.changed', 'brand', 'brand', 'the brand', $before, $after);
            $this->brand->put($after);
        });
    }

    /**
     * Provinces by name, then regions and wards with a number. What is there already stays as it is.
     *
     * @param  list<string>  $provinces
     */
    public function areas(array $provinces, int $regions, int $wards): int
    {
        return DB::transaction(function () use ($provinces, $regions, $wards): int {
            $nation = Area::whereKey(Area::nation()->id)->lockForUpdate()->firstOrFail();
            $added = 0;
            $below = function (Area $above, string $name) use (&$added): Area {
                $there = Area::where('parent_id', $above->id)->whereRaw('lower(name) = lower(?)', [$name])->first();
                $added += $there === null ? 1 : 0;

                return $there ?? $above->addBelow($name);
            };
            foreach ($provinces as $province) {
                $one = $below($nation, $province);
                // Somebody gave it regions already, by hand or in the step before.
                $start = Area::where('parent_id', $one->id)->count();
                for ($n = $start + 1; $n <= $regions; $n++) {
                    $region = $below($one, "Region {$n}");
                    for ($ward = 1; $ward <= $wards; $ward++) {
                        $below($region, "Ward {$ward}");
                    }
                }
            }
            if ($added > 0) {
                $this->history->record('area.added', 'area', $nation->id, $nation->name, after: ['added' => $provinces, 'areas' => $added]);
            }

            return $added;
        });
    }

    /** @param list<array{name: string, phone: string, role: string}> $people */
    public function leaders(User $by, array $people): void
    {
        DB::transaction(function () use ($by, $people): void {
            foreach ($people as $one) {
                $role = $this->roles->find($one['role']);
                if ($role !== null) {
                    $this->people->add($by, ['name' => $one['name'], 'phone' => $one['phone'], 'email' => null], $role, Area::nation());
                }
            }
        });
    }

    /** Switches on what belongs to it, and never anything off. */
    public function package(string $package): int
    {
        $n = 0;
        foreach (self::PACKAGES as $key => [, , $modules]) {
            foreach ($modules as $one) {
                $module = $this->registry->all()[$one] ?? null;
                if ($module?->ready && ! $this->modules->isOn($one)) {
                    $n += count($this->modules->switch($one, true));
                }
            }
            if ($key === $package) {
                break;
            }
        }

        return $n;
    }

    /** @return list<array{key: string, name: string, text: string, href: string, who: string, done: bool, sign?: bool, signed?: array{who: string, on: string, by: string}|null}> What is still missing before real people come */
    public function needs(): array
    {
        $works = Connection::query()->where('status', 'works')->pluck('provider')->flip();

        return [
            ['key' => 'areas', 'name' => 'Wards', 'text' => 'Every farmer belongs to a ward', 'href' => '/hq/areas', 'who' => 'you', 'done' => Area::query()->where('level', 'ward')->exists()],
            ['key' => 'leaders', 'name' => 'People who lead', 'text' => 'At least a national executive and a programme administrator', 'href' => '/hq/people/new', 'who' => 'you', 'done' => Assignment::query()->now()->whereIn('role', ['national-executive', 'programme-administrator'])->distinct()->count('role') === 2],
            ['key' => 'sms', 'name' => 'SMS', 'text' => 'Without it nobody can sign in with a phone', 'href' => '/hq/integrations', 'who' => 'you', 'done' => isset($works['bulksms'])],
            ['key' => 'mail', 'name' => 'Email', 'text' => 'For invitations and reports', 'href' => '/hq/integrations', 'who' => 'you', 'done' => isset($works['brevo'])],
            ['key' => 'logo', 'name' => 'Your logo', 'text' => 'On every page and every paper', 'href' => '/hq/brand', 'who' => 'you', 'done' => $this->brand->get()['logo'] !== null],
            ['key' => 'backup', 'name' => 'A backup that was opened', 'text' => 'Made each night, kept elsewhere, and tried each week', 'href' => '/hq/care', 'who' => 'our team', 'done' => $this->care->backupIsFresh() && ($this->care->noted()['practice']['ok'] ?? false) === true && ($this->care->noted()['backup']['elsewhere'] ?? false) === true],
            ...$this->parts->list(),
            ...$this->checks(),
        ];
    }

    /** @return list<array{key: string, name: string, text: string, href: string, who: string, done: bool, sign: bool, signed: array{who: string, on: string, by: string}|null}> */
    private function checks(): array
    {
        $signed = (array) $this->settings->get('start.checks', []);
        $list = [];
        foreach (self::CHECKS as $key => [$name, $text, $who, $module]) {
            if ($module === null || $this->modules->isOn($module)) {
                $list[] = ['key' => "check-{$key}", 'name' => $name, 'text' => $text, 'href' => '', 'who' => $who, 'done' => isset($signed[$key]), 'sign' => true, 'signed' => $signed[$key] ?? null];
            }
        }

        return $list;
    }

    /** @param string|null $who The person who did it. Null: it must be done again */
    public function sign(User $by, string $key, ?string $who): void
    {
        $signed = (array) $this->settings->get('start.checks', []);
        unset($signed[$key]);
        if ($who !== null) {
            $signed[$key] = ['who' => $who, 'on' => today()->toDateString(), 'by' => $by->name];
        }
        DB::transaction(function () use ($by, $key, $who, $signed): void {
            $this->history->record('start.checked', 'settings', $key, self::CHECKS[$key][0], after: ['who' => $who, 'done' => $who !== null], actor: $by);
            $this->settings->put('start.checks', $signed);
        });
    }
}
