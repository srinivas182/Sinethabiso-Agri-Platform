<?php

namespace Modules\AiHelper;

use Normalizer;

/**
 * Finds an answer in the sentences that an expert checked. It never writes one.
 * The same rules stand in resources/js/lib/helper.ts for a phone without network, and both are tested with content/cases.json.
 */
class Finder
{
    private const ENOUGH = 0.6;

    private const MOST = 3;

    /** @var array<string, string> */
    private array $heads = [];

    /** @var array<string, int> */
    private array $about;

    /** @var array<string, int> */
    private array $small;

    /** @var list<array{Passage, array<string, int>, array<string, int>}> */
    private array $rows;

    /** @var array<string, int> */
    private array $often = [];

    /**
     * @param  array{same: list<list<string>>, about: list<string>, small: string, how: list<string>, mine: list<string>, own: array<string, list<string>>, danger: list<string>, person: list<string>}  $book
     * @param  list<Passage>  $passages
     */
    public function __construct(private readonly array $book, array $passages)
    {
        foreach ($book['same'] as $group) {
            foreach ($group as $word) {
                $this->heads[self::stem($word)] = self::stem($group[0]);
            }
        }
        $this->about = array_flip(array_map(self::stem(...), $book['about']));
        $this->small = array_flip(explode(' ', $book['small']));
        $this->rows = array_map(fn (Passage $one): array => [$one, array_flip($this->wordsOf(implode(' ', $one->text))), array_flip($this->wordsOf(implode(' ', [...array_values($one->title), ...array_values($one->more)])))], $passages);
        foreach ($this->rows as [, $text, $title]) {
            foreach (array_keys($text + $title) as $word) {
                $this->often[$word] = ($this->often[$word] ?? 0) + 1;
            }
        }
    }

    /** @return array{same: list<list<string>>, about: list<string>, small: string, how: list<string>, mine: list<string>, own: array<string, list<string>>, danger: list<string>, person: list<string>} */
    public static function book(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__).'/content/book.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function plain(string $text): string
    {
        $text = (string) preg_replace('/\p{M}/u', '', (string) Normalizer::normalize(str_replace(['’', '‘'], "'", mb_strtolower($text)), Normalizer::FORM_D));

        return trim((string) preg_replace("/[^\p{L}\p{N}']+/u", ' ', $text));
    }

    public static function stem(string $word): string
    {
        $long = mb_strlen($word);

        return match (true) {
            $long > 4 && str_ends_with($word, 'ies') => substr($word, 0, -3).'y',
            $long > 5 && str_ends_with($word, 'ing') => substr($word, 0, -3),
            $long > 4 && preg_match('/(s|x|z|ch|sh|o)es$/', $word) === 1, $long > 4 && str_ends_with($word, 'ed') => substr($word, 0, -2),
            $long > 3 && str_ends_with($word, 's') && ! str_ends_with($word, 'ss') => substr($word, 0, -1),
            default => $word,
        };
    }

    /** @return list<string> */
    public function wordsOf(string $text): array
    {
        $all = [];
        foreach (explode(' ', self::plain($text)) as $one) {
            if (mb_strlen($one) > 1 && ! isset($this->small[$one])) {
                $word = self::stem($one);
                $all[] = $this->heads[$word] ?? $word;
            }
        }

        return array_values(array_unique($all));
    }

    /** Do we know this word? Then it is no name of a person. */
    public function knows(string $word): bool
    {
        $one = self::plain($word);
        $stem = self::stem($one);

        return isset($this->small[$one]) || isset($this->heads[$stem]) || isset($this->often[$this->heads[$stem] ?? $stem]);
    }

    public function find(string $question): Found
    {
        $text = self::plain($question);
        $words = $this->wordsOf($question);
        if (self::has($text, $this->book['danger'])) {
            return new Found('danger');
        }
        $best = $this->best($words);
        if (self::has($text, $this->book['person'])) {
            return new Found('person', passages: $best);
        }
        if (! self::has($text, $this->book['how'])) {
            $mine = self::has($text, $this->book['mine']);
            foreach ($this->book['own'] as $topic => $names) {
                if (self::has($text, $names) && ($mine || (count($words) <= 2 && $best === []))) {
                    return new Found('own', $topic);
                }
            }
        }

        return new Found($best === [] ? 'unknown' : 'lesson', passages: $best);
    }

    /** @param list<string> $phrases */
    public static function has(string $plain, array $phrases): bool
    {
        foreach ($phrases as $one) {
            if (str_contains(" {$plain} ", " {$one} ")) {
                return true;
            }
        }

        return false;
    }

    /**
     * The sentences that hold most of what was asked. A word that we never saw counts against all of them.
     *
     * @param  list<string>  $words
     * @return list<string>
     */
    private function best(array $words): array
    {
        if ($words === []) {
            return [];
        }
        $weights = [];
        foreach ($words as $word) {
            $weights[$word] = log((count($this->rows) + 1) / (($this->often[$word] ?? 0) + 1)) + 0.5;
        }
        $all = array_sum($weights);
        $scored = [];
        foreach ($this->rows as $n => [$one, $text, $title]) {
            $score = 0.0;
            $in = $there = 0;
            foreach ($weights as $word => $weight) {
                if (isset($text[$word])) {
                    $score += $weight * (isset($title[$word]) ? 1.1 : 1);
                    $in++;
                    $there++;
                } elseif (isset($title[$word])) {
                    $score += $weight * 0.75;
                    $there++;
                }
            }
            // One word like "dry" says nothing, unless a lesson is about it. Of two words both must be there.
            // A lesson about fish does not answer a question that names no fish.
            $score *= array_diff_key(array_intersect_key($this->about, $title), $weights) === [] ? 1 : 0.5;
            $score = (count($words) > 2 || $there === count($words)) && (count($words) > 1 || isset($title[$words[0]])) ? $score / $all : 0.0;
            if ($score >= self::ENOUGH && ($in > 0 || $score >= 0.74)) {
                $scored[] = ['id' => $one->id, 'source' => $one->source, 'n' => $n, 'score' => $score, 'in' => $in];
            }
        }
        if ($scored === []) {
            return [];
        }
        usort($scored, fn (array $one, array $other): int => [$other['score'], $other['in'], $one['n']] <=> [$one['score'], $one['in'], $other['n']]);
        $first = $scored[0];
        $some = array_slice(array_values(array_filter($scored, fn (array $one): bool => $one['source'] === $first['source'] && $one['score'] >= $first['score'] - 0.2)), 0, self::MOST);
        usort($some, fn (array $one, array $other): int => $one['n'] <=> $other['n']);

        return array_column($some, 'id');
    }
}
