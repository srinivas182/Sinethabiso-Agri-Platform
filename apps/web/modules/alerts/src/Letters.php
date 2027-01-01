<?php

namespace Modules\Alerts;

use App\Models\User;
use App\Platform\Brand\Brand;
use App\Platform\People\Area;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Modules\Dashboards\Level;

/** The report of an area as a letter. It has no name of a farmer, because email is read on the way. */
class Letters
{
    private const NAMES = ['week' => 'The week', 'month' => 'The month', 'quarter' => 'The quarter'];

    public function __construct(private readonly Level $level, private readonly Brand $brand) {}

    /** @return array{title: string, html: string, text: string} */
    public function of(Area $area, User $to, string $every): array
    {
        $page = $this->level->of($area);
        $day = Carbon::now((string) config('tshala.zone'));
        $title = self::NAMES[$every]." in {$area->name}: ".rtrim((string) $page['lead'], '.');
        $url = url("/hq/today/{$area->id}");

        return [
            'title' => mb_substr($title, 0, 150), 'html' => View::file(__DIR__.'/../views/report.blade.php', ['page' => $page, 'area' => $area, 'person' => $to, 'every' => self::NAMES[$every], 'day' => $day->isoFormat('D MMMM YYYY'), 'brand' => $this->brand->get()['name'], 'url' => $url])->render(),
            'text' => "{$area->name}, {$day->isoFormat('D MMMM YYYY')}\n\n{$page['lead']}\n\n{$url}",
        ];
    }
}
