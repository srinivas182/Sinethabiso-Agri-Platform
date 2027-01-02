<?php

namespace Modules\PlatformHq;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReleasesController
{
    public function __construct(private readonly Releases $releases) {}

    public function index(): Response
    {
        $all = Release::query()->select(['id', 'number', 'version', 'stage', 'stage_at', 'urgent', 'ends_on', 'notes', 'made_by', 'created_at', 'signatures'])->orderByDesc('number')->limit(20)->get();
        $who = Customer::query()->whereNotIn('state', ['stopped'])->selectRaw('channel, count(*) AS n')->groupBy('channel')->pluck('n', 'channel');

        return Inertia::render('platform/Releases', [
            'releases' => $all->map(fn (Release $one): array => ['id' => $one->id, 'version' => $one->version, 'stage' => $one->stage, 'next' => $one->next(), 'urgent' => $one->urgent, 'ends' => $one->ends_on->toDateString(), 'notes' => $one->notes, 'by' => $one->made_by, 'at' => $one->created_at->toIso8601String(), 'signed' => array_map(fn (string $id): string => $this->releases->keys()[$id]['name'] ?? $id, array_keys($one->signatures)), 'trial' => $this->releases->trial($one)]),
            'keys' => array_map(fn (string $id, array $one): array => ['id' => $id, 'name' => $one['name'], 'at' => $one['at']], array_keys($this->releases->keys()), $this->releases->keys()),
            'who' => ['test' => (int) ($who['test'] ?? 0), 'few' => (int) ($who['few'] ?? 0), 'all' => (int) ($who['all'] ?? 0)],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['file' => 'required|file|max:2048'], ['file.*' => 'Choose the file release.json. It is small.']);
        $release = $this->releases->add((string) $request->file('file')?->get(), (string) $request->user()?->name);

        return back()->with('notice', "Version {$release->version} is here. Nobody gets it yet");
    }

    public function step(Release $release): RedirectResponse
    {
        $this->releases->step($release);

        return back()->with('notice', 'More customers get it now');
    }

    public function stop(Release $release): RedirectResponse
    {
        $this->releases->stop($release);

        return back()->with('notice', 'Nobody gets it any more');
    }

    public function addKey(Request $request): RedirectResponse
    {
        $data = $request->validate(['id' => 'required|string|max:40', 'name' => 'required|string|max:80', 'pem' => 'required|string|max:400'], ['id.*' => 'Write a short name.', 'name.*' => 'Whose key is it?', 'pem.*' => 'Paste the public key.']);
        $this->releases->addKey($data['id'], $data['name'], $data['pem']);

        return back()->with('notice', 'We know this key now');
    }

    public function dropKey(string $id): RedirectResponse
    {
        $this->releases->dropKey($id);

        return back()->with('notice', 'This key counts no more here');
    }
}
