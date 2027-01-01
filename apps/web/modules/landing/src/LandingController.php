<?php

namespace Modules\Landing;

use App\Platform\Languages\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LandingController
{
    public function __construct(private readonly Languages $languages) {}

    public function show(Request $request): Response
    {
        $open = $this->languages->open('site');
        $wanted = $request->attributes->get('language', 'en');
        $language = in_array($wanted, $open, true) ? $wanted : 'en';
        app()->setLocale($language);

        return Inertia::render('Landing', [
            'site' => $this->languages->pack($language, 'site'),
            'farmer' => $this->languages->pack(in_array($wanted, $this->languages->open('farmer'), true) ? $wanted : 'en', 'farmer'),
            'choices' => array_intersect_key(Languages::NAMES, array_flip($open)),
            'sizes' => DemoRequest::SIZES,
            'sent' => $request->session()->get('demo-sent', false),
        ]);
    }

    public function ask(Request $request): RedirectResponse
    {
        // A field that people cannot see. Only a robot fills it in, and it learns nothing.
        if (filled($request->input('website'))) {
            return back()->with('demo-sent', true);
        }
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'organisation' => 'required|string|max:160',
            'contact' => ['required', 'string', 'max:160', 'regex:/^([+(]?[0-9][0-9 ()-]{7,18}|[^@\s]+@[^@\s]+\.[^@\s]+)$/'],
            'size' => ['required', Rule::in(DemoRequest::SIZES)],
        ], [
            'name.*' => 'site.form.name.problem',
            'organisation.*' => 'site.form.organisation.problem',
            'contact.*' => 'site.form.contact.problem',
            'size.*' => 'site.form.size.problem',
        ]);
        DemoRequest::create([...$data, 'language' => $request->attributes->get('language', 'en')]);

        return back()->with('demo-sent', true);
    }
}
