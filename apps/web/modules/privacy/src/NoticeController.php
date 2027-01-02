<?php

namespace Modules\Privacy;

use App\Platform\Brand\Brand;
use App\Platform\Privacy\PersonData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** For everybody: what we know, who gets it, and what you can ask for. */
class NoticeController
{
    public function __invoke(Request $request, PersonData $data, Outside $outside, Paper $paper, Brand $brand): Response
    {
        return Inertia::render('privacy/Notice', [
            'name' => $brand->get()['name'], 'officer' => $paper->officer(), 'regulator' => Paper::REGULATOR, 'days' => Rights::DAYS, 'services' => $outside->now(),
            'parts' => array_values(array_map(fn (array $one): array => ['name' => $one['name'], 'picture' => $one['picture'], 'stays' => $one['stays'], 'years' => $one['years']], $data->parts())), 'home' => $request->user() !== null,
        ]);
    }
}
