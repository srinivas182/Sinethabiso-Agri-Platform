<?php

namespace Modules\Support;

use App\Platform\Modules\ModuleManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Help without signing in: who cannot sign in needs it most. */
class HelpController
{
    /** @return list<array{key: string, for: string, title: string, picture: string, words: string, steps: list<array{picture: string, text: string}>, module?: string}> */
    public static function topics(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__).'/content/help.json'), true, flags: JSON_THROW_ON_ERROR)['topics'];
    }

    public function index(Request $request, ModuleManager $modules): Response
    {
        $me = $request->user();

        return Inertia::render('support/Help', [
            'topics' => array_values(array_filter(self::topics(), fn (array $one): bool => ! isset($one['module']) || $modules->isOn($one['module']))),
            'about' => array_map(fn (array $one, string $key): array => ['key' => $key, 'name' => $one[0], 'picture' => $one[1]], Call::ABOUT, array_keys(Call::ABOUT)),
            'who' => $me === null ? null : ['name' => $me->name, 'phone' => $me->phone], 'sent' => $request->session()->get('called'), 'open' => is_string($request->query('about')) ? $request->query('about') : null,
        ]);
    }

    public function call(Request $request, Desk $desk): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:80', 'phone' => 'required|string|max:30', 'about' => ['required', Rule::in(array_keys(Call::ABOUT))], 'words' => 'nullable|string|max:500'],
            ['name.*' => 'Write your name.', 'phone.*' => 'Write your phone number.', 'about.*' => 'Choose what it is about.', 'words.*' => 'Use fewer words.']);
        try {
            $call = $desk->ask($request->user(), ['name' => $data['name'], 'phone' => $data['phone'], 'about' => $data['about'], 'words' => $data['words'] ?? null]);
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['phone' => $wrong->getMessage()]);
        }

        return redirect('/help')->with('called', $call->number);
    }
}
