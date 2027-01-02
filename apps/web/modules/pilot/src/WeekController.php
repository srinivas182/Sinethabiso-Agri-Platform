<?php

namespace Modules\Pilot;

use App\Platform\Languages\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Two touches once a week: how was it, and what was not easy. */
class WeekController
{
    public function __construct(private readonly Pilots $pilots) {}

    public function show(Request $request, Languages $languages): Response|RedirectResponse
    {
        $asks = $this->pilots->asks($request->user());
        if ($asks === null) {
            return redirect('/home');
        }

        return Inertia::render('pilot/Week', ['farmer' => $asks[2], 'done' => $asks[3], 'pack' => $languages->pack($request->user()->language ?? 'en', 'farmer'), 'troubles' => array_map(fn (array $one): array => ['name' => $one[0], 'picture' => $one[1]], Pilots::TROUBLES)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['easy' => ['required', Rule::in(['easy', 'so', 'hard'])], 'wrong' => 'array|max:6', 'wrong.*' => [Rule::in(array_keys(Pilots::TROUBLES))], 'words' => 'nullable|string|max:300'], ['easy.*' => 'Touch a face.', 'words.*' => 'Use fewer words.']);
        $this->pilots->answer($request->user(), $data['easy'], array_values(array_unique($data['wrong'] ?? [])), $data['words'] ?? null);

        return redirect('/my/week');
    }
}
