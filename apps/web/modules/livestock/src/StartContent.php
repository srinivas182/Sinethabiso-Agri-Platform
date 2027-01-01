<?php

namespace Modules\Livestock;

/** Six kinds with numbers that we wrote down. They are drafts until somebody who knows animals opens them. */
class StartContent
{
    public function add(): int
    {
        $file = json_decode((string) file_get_contents(dirname(__DIR__).'/content/start.json'), true, flags: JSON_THROW_ON_ERROR);

        $added = 0;
        foreach ($file['kinds'] as $one) {
            $added += (int) Kind::firstOrCreate(['key' => $one['key']], [...$one, 'name' => ['en' => $one['name']]])->wasRecentlyCreated;
        }

        return $added;
    }
}
