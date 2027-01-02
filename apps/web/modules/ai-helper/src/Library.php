<?php

namespace Modules\AiHelper;

use App\Platform\Languages\Languages;
use App\Platform\Modules\ModuleManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Crops\Crop;
use Modules\Training\Advice;
use Modules\Training\Lesson;
use Modules\Training\LessonFile;

/** Every sentence that the helper may say: open lessons, open advice of this month, open crops and open answers. */
class Library
{
    /** Kept by its mark, so a server never answers with a lesson that was closed a moment ago. */
    private string $mark = '';

    /** @var list<Passage> */
    private array $passages = [];

    private ?Finder $finder = null;

    /* Languages and modules are asked for each time: this object lives longer than one page, and they do not. */

    public function mark(): string
    {
        $row = DB::selectOne("SELECT (SELECT count(*) || coalesce(max(updated_at)::text, '') FROM lessons WHERE published_at IS NOT NULL) || '|' || (SELECT count(*) || coalesce(max(updated_at)::text, '') FROM advice WHERE published_at IS NOT NULL)
            || '|' || (SELECT count(*) || coalesce(max(updated_at)::text, '') FROM helper_answers WHERE published_at IS NOT NULL) || '|' || (SELECT count(*) || coalesce(max(updated_at)::text, '') FROM lesson_files WHERE kind = 'sound') AS mark");
        $crops = app(ModuleManager::class)->isOn('crops') ? (string) DB::table('crops')->whereNotNull('published_at')->selectRaw("count(*) || coalesce(max(updated_at)::text, '') AS m")->value('m') : '';

        return md5($row->mark.$crops.today()->format('Y-m').implode(',', app(Languages::class)->open('farmer')));
    }

    /** @return list<Passage> */
    public function passages(): array
    {
        $this->look();

        return $this->passages;
    }

    public function finder(): Finder
    {
        $this->look();

        return $this->finder ??= new Finder(Finder::book(), $this->passages);
    }

    /**
     * @param  list<string>  $ids
     * @return list<Passage> In the order of the ids, and only what is for this area
     */
    public function some(array $ids, string $path): array
    {
        $known = [];
        foreach ($this->passages() as $one) {
            $known[$one->id] = $one;
        }

        return array_values(array_filter(array_map(fn (string $id): ?Passage => $known[$id] ?? null, $ids), fn (?Passage $one): bool => $one?->for($path) ?? false));
    }

    /** @return list<Passage> What the phone cannot make from the lessons and the advice it has already */
    public function forPhones(): array
    {
        return array_values(array_filter($this->passages(), fn (Passage $one): bool => in_array($one->kind, ['crop', 'answer'], true)));
    }

    private function look(): void
    {
        $mark = $this->mark();
        if ($mark !== $this->mark) {
            $this->finder = null;
            $this->passages = [...$this->lessons(), ...$this->advice(), ...$this->crops(), ...$this->answers()];
            $this->mark = $mark;
        }
    }

    /** @return list<Passage> */
    private function lessons(): array
    {
        $all = [];
        foreach (Lesson::query()->open()->with(['files' => fn ($query) => $query->where('kind', 'sound')])->orderBy('created_at')->orderBy('id')->limit(200)->get() as $lesson) {
            $full = array_flip($lesson->languages());
            foreach ($lesson->steps as $step) {
                $sounds = $lesson->files->where('part', $step['id'])->mapWithKeys(fn (LessonFile $file): array => [$file->language => "/api/v1/lesson-files/{$file->id}"])->all();
                $all[] = new Passage("{$lesson->id}:{$step['id']}", 'lesson', $lesson->id, array_intersect_key($lesson->title, $full), array_intersect_key($step['text'], $full), $step['picture'], $lesson->checked_by, href: "/my/lessons/{$lesson->id}", sounds: $sounds);
            }
        }

        return $all;
    }

    /** @return list<Passage> "Plant your maize now" is wrong in July, so only what is for this month. */
    private function advice(): array
    {
        return array_values(Advice::query()->whereNotNull('published_at')->orderBy('created_at')->orderBy('id')->limit(300)->get()
            ->filter(fn (Advice $one): bool => $one->months === [] || in_array(now()->month, $one->months, true))
            ->map(fn (Advice $one): Passage => new Passage("advice:{$one->id}", 'advice', $one->id, ['en' => 'Advice of this month'], array_filter($one->text, filled(...)), $one->picture, $one->checked_by, area: $one->area_path, href: $one->lesson_id === null ? null : "/my/lessons/{$one->lesson_id}"))->all());
    }

    /** @return list<Passage> */
    private function crops(): array
    {
        if (! app(ModuleManager::class)->isOn('crops')) {
            return [];
        }
        $all = [];
        $packs = [];
        foreach (app(Languages::class)->open('farmer') as $language) {
            $packs[$language] = app(Languages::class)->pack($language, 'farmer')['texts'];
        }
        foreach (Crop::query()->open()->orderBy('created_at')->orderBy('id')->limit(100)->get() as $crop) {
            $say = fn (string $key, array $blanks): array => collect($packs)->map(fn (array $texts, string $language): string => strtr($texts[$key], ['{name}' => $crop->name[$language] ?? $crop->name['en'], ...array_map(fn ($one) => $one($language), $blanks)]))->all();
            if ($crop->months !== []) {
                $months = $crop->months;
                $all[] = new Passage("crop:{$crop->id}:months", 'crop', $crop->id, $crop->name, $say('farmer.ask.crop-months', ['{months}' => fn (string $language): string => implode(', ', array_map(fn (int $month): string => Carbon::create(2027, $month)?->locale($language)->isoFormat('MMMM') ?? '', $months))]), $crop->picture, $crop->checked_by, href: '/my/farm');
            }
            if ($crop->days !== null) {
                $all[] = new Passage("crop:{$crop->id}:days", 'crop', $crop->id, $crop->name, $say('farmer.ask.crop-days', ['{days}' => fn (): string => (string) $crop->days]), $crop->picture, $crop->checked_by, href: '/my/farm');
            }
        }

        return $all;
    }

    /** @return list<Passage> */
    private function answers(): array
    {
        return array_values(Answer::query()->whereNotNull('published_at')->orderByDesc('created_at')->orderBy('id')->limit(500)->get()
            ->map(fn (Answer $one): Passage => new Passage("answer:{$one->id}", 'answer', $one->id, $one->question, $one->text, $one->picture, $one->checked_by, more: $one->question, area: $one->area_path))->all());
    }
}
