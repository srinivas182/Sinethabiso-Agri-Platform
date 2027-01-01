<?php

namespace App\Http\Controllers;

use App\Platform\History\History;
use App\Platform\Languages\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LanguagesController
{
    private const KINDS = ['audio/mp4' => 'm4a', 'video/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/webm' => 'webm', 'video/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3'];

    public function __construct(private readonly Languages $languages, private readonly History $history) {}

    public function index(): Response
    {
        return Inertia::render('hq/Languages', [
            'languages' => Languages::NAMES,
            'groups' => Languages::GROUPS,
            'progress' => array_map(fn (string $group) => $this->languages->progress($group), $this->groups()),
        ]);
    }

    public function show(string $language, string $group): Response
    {
        abort_unless(isset(Languages::NAMES[$language], Languages::GROUPS[$group]), 404);

        return Inertia::render('hq/Translate', [
            'language' => ['code' => $language, 'name' => Languages::NAMES[$language]],
            'group' => ['key' => $group, 'name' => Languages::GROUPS[$group]],
            'rows' => $this->languages->rows($language, $group),
            'open' => in_array($language, $this->languages->open($group), true),
        ]);
    }

    /** Saving a text also says: a person who speaks this language looked at it. */
    public function write(Request $request, string $language): RedirectResponse
    {
        $data = $request->validate(['key' => 'required|string|max:120', 'text' => 'required|string|max:600'], ['text.*' => 'Write the text.']);
        abort_unless($language !== 'en' && isset(Languages::NAMES[$language]) && $this->languages->knows($data['key']), 404);
        $this->sameBlanks($data['key'], $data['text']);

        DB::transaction(function () use ($request, $language, $data): void {
            $this->languages->write($language, $data['key'], $data['text'], $request->user());
            $this->history->record('text.checked', 'text', "{$language}:{$data['key']}", Languages::NAMES[$language], after: ['key' => $data['key'], 'text' => $data['text']]);
        });

        return back();
    }

    public function open(Request $request, string $language, string $group): RedirectResponse
    {
        abort_unless($language !== 'en' && isset(Languages::NAMES[$language], Languages::GROUPS[$group]), 404);
        $open = (bool) $request->validate(['open' => 'required|boolean'])['open'];
        $left = count(array_filter($this->languages->rows($language, $group), fn (array $row) => ! $row['checked']));
        if ($open && $left > 0) {
            throw ValidationException::withMessages(['open' => $left === 1 ? 'One text must still be checked.' : "{$left} texts must still be checked."]);
        }
        $this->languages->setOpen($language, $group, $open);
        $name = Languages::NAMES[$language];
        $this->history->record($open ? 'language.opened' : 'language.closed', 'language', $language, $name, after: ['group' => $group]);

        return back()->with('notice', $open ? "People can now choose {$name}" : "{$name} is hidden. The texts are safe");
    }

    public function record(Request $request, string $language): RedirectResponse
    {
        $request->validate([
            'key' => 'required|string|max:120',
            'voice' => 'required|file|max:2048',
        ], ['voice.*' => 'This recording cannot be used. Please record it again.']);
        $key = (string) $request->string('key');
        abort_unless(isset(Languages::NAMES[$language]) && $this->languages->knows($key), 404);

        $file = $request->file('voice');
        $kind = self::KINDS[(string) $file->getMimeType()] ?? null;
        if ($kind === null) {
            throw ValidationException::withMessages(['voice' => 'This recording cannot be used. Please record it again.']);
        }
        $path = 'voice/'.Str::uuid7().'.'.$kind;
        Storage::put($path, $file->getContent());
        $this->replaceVoice($language, $key, $path);

        return back();
    }

    public function erase(Request $request, string $language): RedirectResponse
    {
        $key = (string) $request->string('key');
        abort_unless(isset(Languages::NAMES[$language]) && $this->languages->knows($key), 404);
        $this->replaceVoice($language, $key, null);

        return back();
    }

    /** The name of a recording never comes back with other sound, so browsers may keep it for ever. */
    public function voice(string $file): StreamedResponse
    {
        abort_unless(Storage::exists("voice/{$file}"), 404);
        $kind = ['m4a' => 'audio/mp4', 'webm' => 'audio/webm', 'ogg' => 'audio/ogg', 'mp3' => 'audio/mpeg'][pathinfo($file, PATHINFO_EXTENSION)];

        return Storage::response("voice/{$file}", $file, ['Content-Type' => $kind, 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** A visitor chooses a language. A cookie remembers it, and the account of a person who is signed in. */
    public function choose(Request $request): RedirectResponse
    {
        $code = $request->validate(['language' => ['required', Rule::in(array_keys(Languages::NAMES))]])['language'];
        $request->user()?->update(['language' => $code]);

        return back()->withCookie(Cookie::make('language', $code, 60 * 24 * 400, sameSite: 'lax'));
    }

    private function replaceVoice(string $language, string $key, ?string $path): void
    {
        $old = DB::transaction(function () use ($language, $key, $path): ?string {
            $this->history->record($path === null ? 'voice.erased' : 'voice.recorded', 'text', "{$language}:{$key}", Languages::NAMES[$language], after: ['key' => $key]);

            return $this->languages->keepVoice($language, $key, $path);
        });
        if ($old !== null) {
            Storage::delete($old);
        }
    }

    /** "{name}" must come back in the translation, or a farmer would see a sentence without the name. */
    private function sameBlanks(string $key, string $text): void
    {
        $source = $this->languages->source($this->languages->groupOf($key))[$key];
        preg_match_all('/\{[a-z]+\}/', $source, $wanted);
        foreach ($wanted[0] as $blank) {
            if (! str_contains($text, $blank)) {
                throw ValidationException::withMessages(['text' => "Keep {$blank} in the text. The platform fills it in."]);
            }
        }
    }

    /** @return array<string, string> */
    private function groups(): array
    {
        $keys = array_keys(Languages::GROUPS);

        return array_combine($keys, $keys);
    }
}
