<?php

namespace Modules\AiHelper;

/** One sentence that an expert checked, and where it comes from. */
final readonly class Passage
{
    /**
     * @param  string  $kind  lesson, advice, crop or answer
     * @param  array<string, string>  $title
     * @param  array<string, string>  $text
     * @param  array<string, string>  $more  More words that lead here, like a question that was asked before
     * @param  string|null  $area  The path of the area it is for. Null is everywhere.
     * @param  array<string, string>  $sounds  Language => address of the recording
     */
    public function __construct(
        public string $id, public string $kind, public string $source, public array $title, public array $text, public string $picture, public ?string $by,
        public array $more = [], public ?string $area = null, public ?string $href = null, public array $sounds = [],
    ) {}

    public function for(string $path): bool
    {
        return $this->area === null || str_starts_with($path, $this->area);
    }

    /** @return array<string, mixed> As a farmer sees it, in the language if it is there, else in English */
    public function toPage(string $language): array
    {
        $spoken = isset($this->text[$language]) ? $language : 'en';

        return ['id' => $this->id, 'kind' => $this->kind, 'text' => $this->text[$spoken], 'picture' => $this->picture, 'from' => $this->title[$language] ?? $this->title['en'], 'by' => $this->by, 'href' => $this->href, 'sound' => $this->sounds[$spoken] ?? null];
    }
}
