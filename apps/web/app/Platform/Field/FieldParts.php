<?php

namespace App\Platform\Field;

use App\Models\User;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Access;
use Closure;
use Illuminate\Support\Carbon;

/**
 * What other modules add to a farmer and to the field app.
 * The field app does not know them: a module that is off offers nothing.
 */
class FieldParts
{
    /** @var array<string, array{string, Closure(User, array<string, mixed>, Carbon): array<string, mixed>}> */
    private array $work = [];

    /** @var array<string, array{string, Closure(User): array{string, Closure(): mixed}}> */
    private array $news = [];

    /** @var array<string, array{string, Closure(list<string>): array<string, mixed>, list<string>}> */
    private array $facts = [];

    /** @var array<string, array{string, Closure(User, string): ((Closure(string): void)|null)}> */
    private array $photos = [];

    /** @param Closure(User, string): ((Closure(string): void)|null) $find Finds the thing in the photo. Null: this person may not, or it is gone. */
    public function photo(string $module, string $name, Closure $find): void
    {
        $this->photos[$name] = [$module, $find];
    }

    /** @return (Closure(string): void)|null What keeps the path of the photo */
    public function photoFor(User $me, string $name, string $id): ?Closure
    {
        [$module, $find] = $this->photos[$name] ?? [null, null];

        return $module !== null && $this->isOn($module) ? $find($me, $id) : null;
    }

    /** @var list<array{string, string, bool}> */
    private array $workers = [];

    /** People with this right may use the field app. With "farmers" the farmers of their wards come to the phone. */
    public function worker(string $module, string $ability, bool $farmers = false): void
    {
        $this->workers[] = [$module, $ability, $farmers];
    }

    /** @return list<string> */
    public function rights(bool $farmersOnly = false): array
    {
        $rights = ['farmers.write', 'training.write'];
        foreach ($this->workers as [$module, $ability, $farmers]) {
            if ((! $farmersOnly || $farmers) && $this->isOn($module)) {
                $rights[] = $ability;
            }
        }

        return $rights;
    }

    /** @var array{string, Closure(list<mixed>): array<string, mixed>}|null */
    private ?array $beside = null;

    /** @param Closure(list<mixed>): array<string, mixed> $help Problem id => what stands beside it in the list of the office. */
    public function besideProblems(string $module, Closure $help): void
    {
        $this->beside = [$module, $help];
    }

    /**
     * @param  list<mixed>  $problems
     * @return array<string, mixed>
     */
    public function besideOf(array $problems): array
    {
        return $this->beside !== null && $problems !== [] && $this->isOn($this->beside[0]) ? $this->beside[1]($problems) : [];
    }

    /** @var array<string, array{string, Closure(string): mixed, list<string>}> */
    private array $cards = [];

    /**
     * @param  Closure(string): mixed  $card  What the page of one farmer shows from this module.
     * @param  list<string>  $rights  Only for who may do one of these. Nothing: for everybody who sees the farmer
     */
    public function card(string $module, string $name, Closure $card, array $rights = []): void
    {
        $this->cards[$name] = [$module, $card, $rights];
    }

    /** @return array<string, mixed> */
    public function cardsOf(string $farmer, User $me): array
    {
        $all = [];
        foreach ($this->cards as $name => [$module, $card, $rights]) {
            if ($this->isOn($module) && $this->isFor($me, $rights)) {
                $all[$name] = $card($farmer);
            }
        }

        return $all;
    }

    /** @param Closure(User, array<string, mixed>, Carbon): array<string, mixed> $do Work that a phone wrote down. */
    public function work(string $module, string $kind, Closure $do): void
    {
        $this->work[$kind] = [$module, $do];
    }

    /** @param Closure(User): array{string, Closure(): mixed} $news A mark that changes with the content, and the content. */
    public function news(string $module, string $name, Closure $news): void
    {
        $this->news[$name] = [$module, $news];
    }

    /**
     * @param  Closure(list<string>): array<string, mixed>  $facts  Farmer id => what this module knows. One query for all.
     * @param  list<string>  $rights  Only for who may do one of these. Nothing: for everybody who has the farmer on the phone
     */
    public function facts(string $module, string $name, Closure $facts, array $rights = []): void
    {
        $this->facts[$name] = [$module, $facts, $rights];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null Null when no module that is on knows this kind of work
     */
    public function do(string $kind, User $me, array $data, Carbon $at): ?array
    {
        [$module, $do] = $this->work[$kind] ?? [null, null];

        return $module !== null && $this->isOn($module) ? $do($me, $data, $at) : null;
    }

    /**
     * Only what the phone does not have yet.
     *
     * @param  array<string, string>  $has
     * @return array<string, array{mark: string, value: mixed}>
     */
    public function newsFor(User $me, array $has): array
    {
        $all = [];
        foreach ($this->news as $name => [$module, $news]) {
            // Off is news too: then nothing of it may stay on the screen.
            [$mark, $value] = $this->isOn($module) ? $news($me) : ['off', fn () => null];
            if (($has[$name] ?? null) !== $mark) {
                $all[$name] = ['mark' => $mark, 'value' => $value()];
            }
        }

        return $all;
    }

    /**
     * @param  list<string>  $farmers
     * @return array<string, array<string, mixed>> name => [farmer id => facts]
     */
    public function factsOf(array $farmers, User $me): array
    {
        $all = [];
        foreach ($this->facts as $name => [$module, $facts, $rights]) {
            if ($farmers !== [] && $this->isOn($module) && $this->isFor($me, $rights)) {
                $all[$name] = $facts($farmers);
            }
        }

        return $all;
    }

    /** @param list<string> $rights */
    private function isFor(User $me, array $rights): bool
    {
        return $rights === [] || array_filter($rights, fn (string $one): bool => app(Access::class)->may($me, $one)) !== [];
    }

    private function isOn(string $module): bool
    {
        return app(ModuleManager::class)->isOn($module);
    }
}
