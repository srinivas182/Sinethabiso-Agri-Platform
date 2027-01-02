<?php

namespace App\Http\Controllers;

use App\Platform\Brand\Brand;
use App\Platform\History\History;
use App\Platform\Languages\Languages;
use App\Platform\Modules\ModuleException;
use App\Platform\Modules\ModuleManager;
use App\Platform\People\Area;
use App\Platform\People\PeopleException;
use App\Platform\People\Phone;
use App\Platform\People\Roles;
use App\Platform\Settings\Settings;
use App\Platform\Start\Setup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** A new customer: one question on a page, and at the end a list of what is still missing. */
class StartController
{
    public function __construct(private readonly Setup $setup) {}

    public function show(Request $request, Brand $brand, Roles $roles, Settings $settings, ModuleManager $modules): Response
    {
        $asked = $request->query('step');
        $step = is_string($asked) && in_array($asked, [...Setup::STEPS, 'list'], true) ? $asked : ($this->setup->next() ?? 'list');

        return Inertia::render('hq/Start', [
            'step' => $step, 'steps' => Setup::STEPS, 'passed' => $this->setup->passed(), 'saved' => $brand->get(), 'looks' => Setup::LOOKS,
            'provinces' => $step === 'areas' ? AreasController::PROVINCES : [], 'there' => $step === 'areas' ? Area::query()->whereIn('level', ['province'])->whereNull('closed_at')->pluck('name') : [],
            'packages' => array_map(fn (array $one, string $key): array => ['key' => $key, 'name' => $one[0], 'text' => $one[1], 'on' => collect($one[2])->every(fn (string $module): bool => $modules->isOn($module))], Setup::PACKAGES, array_keys(Setup::PACKAGES)),
            'leaders' => array_values(array_filter(array_map(fn (string $key): ?array => ($role = $roles->find($key)) === null ? null : ['key' => $key, 'name' => $role->name, 'text' => $role->sentence], Setup::LEADERS))),
            'names' => Languages::NAMES, 'wanted' => $settings->get('languages.wanted', []), 'contact' => $settings->get('privacy.officer', (object) []),
            'needs' => $step === 'list' ? $this->setup->needs() : [],
        ]);
    }

    public function save(Request $request, string $step, Settings $settings, History $history): RedirectResponse
    {
        abort_unless(in_array($step, Setup::STEPS, true), 404);
        if (! $request->boolean('skip')) {
            match ($step) {
                'look' => $this->look($request),
                'areas' => $this->areas($request),
                'people' => $this->people($request),
                'modules' => $this->modules($request),
                'languages' => $this->languages($request, $settings, $history),
                default => $this->contact($request, $settings, $history),
            };
        }
        $this->setup->pass($step);

        return redirect('/hq/start');
    }

    public function sign(Request $request, string $check): RedirectResponse
    {
        abort_unless(isset(Setup::CHECKS[$check]), 404);
        $data = $request->validate(['done' => 'required|boolean', 'who' => 'required_if:done,true|nullable|string|min:3|max:120'], ['who.*' => 'Write who did it.']);
        $this->setup->sign($request->user(), $check, $request->boolean('done') ? trim((string) $data['who']) : null);

        return back();
    }

    private function look(Request $request): void
    {
        $data = $request->validate(['name' => 'required|string|max:40', 'look' => ['required', Rule::in(array_keys(Setup::LOOKS))]], ['name.*' => 'Write the name of the programme.', 'look.*' => 'Choose a colour.']);
        $this->setup->look(trim($data['name']), $data['look']);
    }

    private function areas(Request $request): void
    {
        $data = $request->validate(['provinces' => 'required|array|min:1|max:60', 'provinces.*' => 'string|max:80', 'regions' => 'required|integer|between:1,20', 'wards' => 'required|integer|between:0,40'], ['provinces.*' => 'Choose at least one province.', 'regions.*' => 'From 1 to 20.', 'wards.*' => 'From 0 to 40.']);
        $this->setup->areas(array_values($data['provinces']), (int) $data['regions'], (int) $data['wards']);
    }

    private function people(Request $request): void
    {
        $data = $request->validate(['people' => 'required|array|min:1|max:10', 'people.*.name' => 'required|string|max:80', 'people.*.phone' => 'required|string|max:30', 'people.*.role' => ['required', Rule::in(Setup::LEADERS)]], ['people.*.name.*' => 'Write the name.', 'people.*.phone.*' => 'Write the phone number.', 'people.*' => 'Write at least one person, or skip this.']);
        $people = [];
        foreach (array_values($data['people']) as $n => $one) {
            $phone = Phone::clean($one['phone']) ?? throw ValidationException::withMessages(["people.{$n}.phone" => 'This is no phone number.']);
            $people[] = ['name' => trim($one['name']), 'phone' => $phone, 'role' => $one['role']];
        }
        try {
            $this->setup->leaders($request->user(), $people);
        } catch (PeopleException $problem) {
            throw ValidationException::withMessages(['people' => $problem->getMessage()]);
        }
    }

    private function modules(Request $request): void
    {
        $package = $request->validate(['package' => ['required', Rule::in(array_keys(Setup::PACKAGES))]], ['package.*' => 'Choose one.'])['package'];
        try {
            $this->setup->package($package);
        } catch (ModuleException $problem) {
            throw ValidationException::withMessages(['package' => $problem->getMessage()]);
        }
    }

    /** A language opens only when a person who speaks it checked every text. Here we only write down what is wanted. */
    private function languages(Request $request, Settings $settings, History $history): void
    {
        $wanted = array_values($request->validate(['languages' => 'array', 'languages.*' => [Rule::in(array_keys(Languages::NAMES))]])['languages'] ?? []);
        DB::transaction(function () use ($wanted, $settings, $history): void {
            $history->record('languages.wanted', 'settings', 'languages', 'Languages', after: ['wanted' => $wanted]);
            $settings->put('languages.wanted', $wanted);
        });
    }

    private function contact(Request $request, Settings $settings, History $history): void
    {
        $data = $request->validate(['name' => 'required|string|max:80', 'contact' => 'required|string|max:120'], ['name.*' => 'Write the name.', 'contact.*' => 'Write a phone or an email.']);
        DB::transaction(function () use ($data, $settings, $history): void {
            $old = (array) $settings->get('privacy.officer', []);
            $history->record('privacy.officer', 'settings', 'privacy', $data['name'], $old, $data);
            $settings->put('privacy.officer', ['registered' => $old['registered'] ?? null, ...$data]);
        });
    }
}
