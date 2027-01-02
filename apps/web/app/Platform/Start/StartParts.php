<?php

namespace App\Platform\Start;

use App\Platform\Modules\ModuleManager;
use Closure;

/** What each module still needs before real people use it. The list on the page Start is made of these. */
class StartParts
{
    /** @var list<array{string, array{key: string, name: string, text: string, href: string, who: string, done: Closure(): bool}}> */
    private array $all = [];

    /**
     * @param  string  $who  Who can do it: you, an expert, a lawyer, an accountant, a speaker
     * @param  Closure(): bool  $done
     */
    public function need(string $module, string $key, string $name, string $text, string $href, string $who, Closure $done): void
    {
        $this->all[] = [$module, compact('key', 'name', 'text', 'href', 'who', 'done')];
    }

    /** @return list<array{key: string, name: string, text: string, href: string, who: string, done: bool}> Only of modules that are on */
    public function list(): array
    {
        $list = [];
        foreach ($this->all as [$module, $one]) {
            if (app(ModuleManager::class)->isOn($module)) {
                $list[] = [...$one, 'done' => ($one['done'])()];
            }
        }

        return $list;
    }
}
