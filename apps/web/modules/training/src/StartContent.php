<?php

namespace Modules\Training;

use App\Platform\People\Area;

/**
 * The lessons and advice that come with the platform. They arrive as drafts:
 * a person who knows farming in this country reads them before a farmer does.
 */
class StartContent
{
    /** Adds only what is not here yet. What somebody changed is never written over. */
    public function add(): int
    {
        $file = json_decode((string) file_get_contents(dirname(__DIR__).'/content/start.json'), true, flags: JSON_THROW_ON_ERROR);
        $english = fn (string $text): array => ['en' => $text];
        $added = 0;
        foreach ($file['lessons'] as $one) {
            $lesson = Lesson::firstOrCreate(['key' => $one['key']], [
                ...$one, 'title' => $english($one['title']),
                'steps' => array_map(fn (array $step) => [...$step, 'text' => $english($step['text'])], $one['steps']),
                'questions' => array_map(fn (array $question) => [
                    ...$question, 'text' => $english($question['text']),
                    'options' => array_map(fn (array $option) => [...$option, 'text' => $english($option['text'])], $question['options']),
                ], $one['questions']),
            ]);
            $added += (int) $lesson->wasRecentlyCreated;
        }
        $nation = Area::nation();
        foreach ($file['advice'] as $one) {
            $advice = Advice::firstOrCreate(['key' => $one['key']], [
                ...array_diff_key($one, ['lesson' => 1]), 'text' => $english($one['text']), 'area_id' => $nation->id, 'area_path' => $nation->path,
                'lesson_id' => $one['lesson'] === null ? null : Lesson::where('key', $one['lesson'])->value('id'),
            ]);
            $added += (int) $advice->wasRecentlyCreated;
        }

        return $added;
    }
}
