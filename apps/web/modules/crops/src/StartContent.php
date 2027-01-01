<?php

namespace Modules\Crops;

/** Twelve crops of South Africa with growing times that we wrote down. They are drafts until somebody who knows farming opens them. */
class StartContent
{
    public function add(): int
    {
        $file = json_decode((string) file_get_contents(dirname(__DIR__).'/content/start.json'), true, flags: JSON_THROW_ON_ERROR);

        $added = 0;
        foreach ($file['crops'] as $one) {
            $added += (int) Crop::firstOrCreate(['key' => $one['key']], [...$one, 'name' => ['en' => $one['name']]])->wasRecentlyCreated;
        }

        return $added;
    }
}
