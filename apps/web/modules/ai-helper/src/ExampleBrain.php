<?php

namespace Modules\AiHelper;

use LogicException;

/** For tests and the demo. It knows a few questions by heart, and every page of the office calls it an example. */
class ExampleBrain implements Brain
{
    /** Words of a question => the start of our sentence that answers it */
    private const KNOWN = [
        'pant' => 'Chickens suffer in the heat', 'zishisa' => 'Chickens suffer in the heat', 'fan' => 'Chickens suffer in the heat',
        'deep' => 'Put the seed as deep', 'ngijule' => 'Put the seed as deep', 'roots' => 'Make the hole as deep', 'amanzi' => 'Give water early',
    ];

    public function __construct(private readonly Library $library)
    {
        if (app()->isProduction()) {
            throw new LogicException('The example must never answer a real farmer.');
        }
    }

    public function key(): string
    {
        return 'example';
    }

    public function name(): string
    {
        return 'an example';
    }

    public function choose(string $question, array $passages): Choice
    {
        $words = explode(' ', Finder::plain($question));
        foreach (self::KNOWN as $word => $start) {
            foreach (in_array($word, $words, true) ? $passages : [] as $one) {
                if (str_starts_with($one->text['en'], $start)) {
                    return new Choice('lesson', passages: [$one->id]);
                }
            }
        }
        $found = $this->library->finder()->find($question);

        return new Choice($found->kind, $found->topic, $found->passages);
    }

    public function pick(string $question, array $numbers): Choice
    {
        return new Choice('unknown');
    }
}
