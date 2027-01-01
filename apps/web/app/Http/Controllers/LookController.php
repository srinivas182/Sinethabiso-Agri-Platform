<?php

namespace App\Http\Controllers;

use App\Platform\Languages\Languages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Every building block on one page, with the farmer screens in any language. For the people who build and translate. */
class LookController
{
    public function __invoke(Request $request, Languages $languages): Response
    {
        $language = (string) $request->query('language', 'en');
        $language = isset(Languages::NAMES[$language]) ? $language : 'en';

        return Inertia::render('hq/Look', [
            'languages' => Languages::NAMES,
            'farmer' => $languages->pack($language, 'farmer'),
        ]);
    }
}
