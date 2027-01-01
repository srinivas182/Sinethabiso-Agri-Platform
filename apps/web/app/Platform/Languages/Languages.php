<?php

namespace App\Platform\Languages;

use App\Models\User;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\Cache;

/**
 * The words people see, and the voice that reads them.
 *
 * English is the source. Another language stays a draft until a person who speaks it
 * has checked every text of a group. Only then can visitors choose it for that group.
 */
class Languages
{
    /** The eleven written official languages of South Africa, each by its own name. */
    public const NAMES = [
        'en' => 'English', 'zu' => 'isiZulu', 'xh' => 'isiXhosa', 'af' => 'Afrikaans', 'nso' => 'Sepedi', 'tn' => 'Setswana',
        'st' => 'Sesotho', 'ts' => 'Xitsonga', 'ss' => 'siSwati', 've' => 'Tshivenḓa', 'nr' => 'isiNdebele',
    ];

    public const GROUPS = ['farmer' => 'Farmer screens', 'site' => 'Public website', 'sms' => 'Messages by SMS'];

    private const CACHE = 'tshala.texts.';

    public function __construct(private readonly Settings $settings) {}

    /** @return array<string, string> The English texts of a group */
    public function source(string $group): array
    {
        return $this->file('en', $group);
    }

    /**
     * Everything one page needs: a text for each key, and the address of each recording.
     *
     * @return array{language: string, texts: array<string, string>, voices: array<string, string>}
     */
    public function pack(string $language, string $group): array
    {
        return Cache::remember($this->cacheKey($language, $group), 3600, function () use ($language, $group): array {
            $texts = $voices = [];
            foreach ($this->rows($language, $group) as $row) {
                $texts[$row['key']] = $row['text'] ?? $row['source'];
                if ($row['voice'] !== null) {
                    $voices[$row['key']] = $row['voice'];
                }
            }

            return ['language' => $language, 'texts' => $texts, 'voices' => $voices];
        });
    }

    /**
     * @return list<array{key: string, source: string, text: string|null, checked: bool, voice: string|null, voiceOld: bool}>
     */
    public function rows(string $language, string $group): array
    {
        $file = $this->file($language, $group);
        $saved = Translation::where('language', $language)->get()->keyBy('key');
        $rows = [];
        foreach ($this->source($group) as $key => $source) {
            $row = $saved->get($key);
            $text = $row->text ?? $file[$key] ?? null;
            $fingerprint = $text === null ? null : self::fingerprint($source, $text);
            $rows[] = [
                'key' => $key,
                'source' => $source,
                'text' => $text,
                'checked' => $language === 'en' || ($fingerprint !== null && $row?->checked_for === $fingerprint),
                'voice' => $row?->voice_path !== null && $row->voice_for === $fingerprint ? '/voice/'.basename($row->voice_path) : null,
                'voiceOld' => $row?->voice_path !== null && $row->voice_for !== $fingerprint,
            ];
        }

        return $rows;
    }

    /** @return array<string, array{texts: int, written: int, checked: int, spoken: int, open: bool}> */
    public function progress(string $group): array
    {
        $progress = [];
        foreach (array_keys(self::NAMES) as $language) {
            $rows = $this->rows($language, $group);
            $progress[$language] = [
                'texts' => count($rows),
                'written' => count(array_filter($rows, fn ($row) => $row['text'] !== null)),
                'checked' => count(array_filter($rows, fn ($row) => $row['checked'])),
                'spoken' => count(array_filter($rows, fn ($row) => $row['voice'] !== null)),
                'open' => in_array($language, $this->open($group), true),
            ];
        }

        return $progress;
    }

    /** @return list<string> The languages visitors can choose */
    public function open(string $group): array
    {
        return array_values(array_unique(['en', ...$this->settings->get("languages.open.{$group}", [])]));
    }

    public function setOpen(string $language, string $group, bool $open): void
    {
        $others = array_values(array_diff($this->open($group), [$language, 'en']));
        $this->settings->put("languages.open.{$group}", $open ? [...$others, $language] : $others);
    }

    public function write(string $language, string $key, string $text, User $person): Translation
    {
        $row = Translation::updateOrCreate(['language' => $language, 'key' => $key], [
            'text' => $text,
            'checked_for' => self::fingerprint($this->sourceOf($key), $text),
            'checked_by' => $person->id,
        ]);
        $this->forget($language);

        return $row;
    }

    public function keepVoice(string $language, string $key, ?string $path): ?string
    {
        $row = Translation::firstOrNew(['language' => $language, 'key' => $key]);
        $old = $row->voice_path;
        $text = $row->text ?? $this->file($language, $this->groupOf($key))[$key] ?? null;
        $row->fill([
            'voice_path' => $path,
            'voice_for' => $path === null || $text === null ? null : self::fingerprint($this->sourceOf($key), $text),
        ])->save();
        $this->forget($language);

        return $old;
    }

    public function groupOf(string $key): string
    {
        return explode('.', $key)[0];
    }

    public function knows(string $key): bool
    {
        $group = $this->groupOf($key);

        return isset(self::GROUPS[$group]) && isset($this->source($group)[$key]);
    }

    private function sourceOf(string $key): string
    {
        return $this->source($this->groupOf($key))[$key];
    }

    /** The content of the files is part of the key, so a release with new texts shows them at once. */
    private function cacheKey(string $language, string $group): string
    {
        $files = array_map(fn (string $one) => (string) @md5_file(base_path("texts/{$one}/{$group}.json")), ['en', $language]);

        return self::CACHE."{$language}.{$group}.".md5(implode($files));
    }

    private function forget(string $language): void
    {
        foreach (array_keys(self::GROUPS) as $group) {
            Cache::forget($this->cacheKey($language, $group));
        }
    }

    private static function fingerprint(string $source, string $text): string
    {
        return hash('sha256', $source."\n".$text);
    }

    /** @return array<string, string> */
    private function file(string $language, string $group): array
    {
        $file = base_path("texts/{$language}/{$group}.json");

        return is_file($file) ? json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : [];
    }
}
