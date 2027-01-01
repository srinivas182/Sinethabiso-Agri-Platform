<?php

namespace App\Http\Controllers;

use App\Platform\Integrations\Catalog;
use App\Platform\Integrations\Connection;
use App\Platform\Integrations\Connections;
use App\Platform\Integrations\Provider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationsController
{
    public function __construct(private readonly Catalog $catalog, private readonly Connections $connections) {}

    public function index(): Response
    {
        $saved = Connection::all()->keyBy('provider');

        return Inertia::render('hq/Integrations', [
            'providers' => array_values(array_map(function (Provider $provider) use ($saved): array {
                $connection = $saved->get($provider->key);

                return [
                    'key' => $provider->key,
                    'name' => $provider->name,
                    'group' => $provider->group,
                    'purpose' => $provider->purpose,
                    'icon' => $provider->icon,
                    'ready' => $provider->isReady(),
                    'sprint' => $provider->sprint,
                    // Keys never leave the server. The page only learns which fields are filled.
                    'fields' => array_map(fn (array $field) => [
                        ...$field,
                        'filled' => filled($connection?->credentials[$field['name']] ?? null),
                    ], $provider->fields),
                    'status' => $connection->status ?? 'empty',
                    'message' => $connection?->message,
                    'testedAt' => $connection?->tested_at?->toIso8601String(),
                ];
            }, $this->catalog->all())),
        ]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        $provider = $this->ready($key);
        $saved = Connection::where('provider', $key)->first();
        $rules = $labels = [];
        foreach ($provider->fields as $field) {
            $has = filled($saved?->credentials[$field['name']] ?? null);
            $rules[$field['name']] = [$has ? 'nullable' : 'required', 'string', 'max:1000'];
            $labels[$field['name'].'.required'] = "Write the {$field['label']}.";
        }
        $connection = $this->connections->save($provider, $request->validate($rules, $labels));

        return back()->with('notice', $connection->status === 'works' ? "{$provider->name} is connected" : null);
    }

    public function test(string $key): RedirectResponse
    {
        $provider = $this->ready($key);
        $this->connections->test(Connection::where('provider', $key)->firstOrFail());

        return back()->with('notice', "{$provider->name} was tested");
    }

    public function destroy(string $key): RedirectResponse
    {
        $provider = $this->ready($key);
        $this->connections->remove($provider);

        return back()->with('notice', "The keys of {$provider->name} are erased");
    }

    private function ready(string $key): Provider
    {
        $provider = $this->catalog->find($key);
        abort_unless($provider?->isReady() === true, 404);

        return $provider;
    }
}
