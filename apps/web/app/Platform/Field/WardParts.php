<?php

namespace App\Platform\Field;

use App\Models\User;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use Closure;
use Illuminate\Support\Carbon;

/**
 * What each module knows about a ward: numbers, and what waits for a decision.
 * The pages for managers do not know the modules, so a module that is off is simply not there.
 */
class WardParts
{
    /** @var list<array{string, Closure(Area): array<string, int|float>}> */
    private array $numbers = [];

    /** @var list<array{string, Closure(User, Area): list<array<string, mixed>>}> */
    private array $waiting = [];

    /** @var list<array{string, Closure(Area): array<string, string>}> */
    private array $calls = [];

    /** @var list<array{string, Closure(string, Carbon, Carbon): array<string, float>}> */
    private array $came = [];

    /** @var list<array{string, Closure(string, Carbon): array<string, array<string, float>>}> */
    private array $comes = [];

    /** @param Closure(Area): array<string, int|float> $count Two modules may give the same number. Then it is added up. */
    public function number(string $module, Closure $count): void
    {
        $this->numbers[] = [$module, $count];
    }

    /** @param Closure(User, Area): list<array<string, mixed>> $list What a person decides here: picture, tone, title, text and href. */
    public function waits(string $module, Closure $list): void
    {
        $this->waiting[] = [$module, $list];
    }

    /** @param Closure(Area): array<string, string> $calls Farmer id => why she needs somebody soon. */
    public function call(string $module, Closure $calls): void
    {
        $this->calls[] = [$module, $calls];
    }

    /** @param Closure(string, Carbon, Carbon): array<string, float> $came Path of an area, from a month to a month => product => what was brought. */
    public function came(string $module, Closure $came): void
    {
        $this->came[] = [$module, $came];
    }

    /** @param Closure(string, Carbon): array<string, array<string, float>> $comes Path of an area, until a day => product => week => what we expect, from next week on. */
    public function comes(string $module, Closure $comes): void
    {
        $this->comes[] = [$module, $comes];
    }

    /** @return array<string, float> */
    public function cameTo(string $path, Carbon $from, Carbon $to): array
    {
        $all = [];
        foreach ($this->came as [$module, $came]) {
            if ($this->isOn($module)) {
                $all += $came($path, $from, $to);
            }
        }

        return $all;
    }

    /** @return array<string, array<string, float>> */
    public function comesTo(string $path, Carbon $to): array
    {
        $all = [];
        foreach ($this->comes as [$module, $comes]) {
            if ($this->isOn($module)) {
                $all += $comes($path, $to);
            }
        }

        return $all;
    }

    /** @return array<string, int|float> */
    public function numbersOf(Area $ward): array
    {
        $all = [];
        foreach ($this->numbers as [$module, $count]) {
            if ($this->isOn($module)) {
                foreach ($count($ward) as $name => $value) {
                    $all[$name] = ($all[$name] ?? 0) + $value;
                }
            }
        }

        return $all;
    }

    /** @return list<array<string, mixed>> The most urgent first */
    public function waitingFor(User $me, Area $ward): array
    {
        $all = [];
        foreach ($this->waiting as [$module, $list]) {
            if ($this->isOn($module)) {
                $all = [...$all, ...$list($me, $ward)];
            }
        }
        $order = ['bad' => 0, 'wait' => 1, 'good' => 2];
        usort($all, fn (array $one, array $other): int => $order[$one['tone']] <=> $order[$other['tone']]);

        return $all;
    }

    /** @return array<string, string> */
    public function callsFrom(Area $ward): array
    {
        $all = [];
        foreach ($this->calls as [$module, $calls]) {
            if ($this->isOn($module)) {
                $all += $calls($ward);
            }
        }

        return $all;
    }

    private function isOn(string $module): bool
    {
        return app(ModuleManager::class)->isOn($module);
    }
}
