<?php

namespace Modules\Nursery;

use Modules\Crops\Crop;

/** Growing times that we wrote down for seven crops. They are drafts until a person who knows nurseries opens them. */
class StartContent
{
    public function add(): int
    {
        $ways = json_decode((string) file_get_contents(dirname(__DIR__).'/content/start.json'), true, flags: JSON_THROW_ON_ERROR)['ways'];
        $added = 0;
        foreach (Crop::query()->whereIn('key', array_keys($ways))->get() as $crop) {
            $added += (int) Way::firstOrCreate(['crop_id' => $crop->id], $ways[$crop->key])->wasRecentlyCreated;
        }

        return $added;
    }
}
