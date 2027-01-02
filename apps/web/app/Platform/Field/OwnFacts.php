<?php

namespace App\Platform\Field;

use App\Platform\Modules\ModuleManager;
use Closure;

/**
 * What each module can tell a farmer about the farmer's own farm, in one or two short lines.
 * A line is a text of the farmer screens with its blanks, so it is in every language. It never leaves the platform.
 *
 * @phpstan-type Line array{picture: string, key: string, blanks: array<string, string>}
 */
class OwnFacts
{
    /** @var array<string, array{string, string, Closure(string, string): list<Line>}> */
    private array $all = [];

    /**
     * @param  string  $topic  money, slips, plants, farm or officer
     * @param  string  $href  The farmer's own page about it
     * @param  Closure(string, string): list<Line>  $tell  Gets the farmer and the language
     */
    public function tell(string $module, string $topic, string $href, Closure $tell): void
    {
        $this->all[$topic] = [$module, $href, $tell];
    }

    public function has(?string $topic): bool
    {
        return isset($this->all[$topic ?? '']) && app(ModuleManager::class)->isOn($this->all[$topic ?? ''][0]);
    }

    public function href(string $topic): string
    {
        return $this->all[$topic][1];
    }

    /** @return list<Line> */
    public function of(string $topic, string $farmer, string $language): array
    {
        return $this->has($topic) ? $this->all[$topic][2]($farmer, $language) : [];
    }
}
