<?php

namespace Modules\PlatformHq;

use App\Platform\Modules\ModuleManifest;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomersController
{
    public function __construct(private readonly Customers $customers) {}

    public function index(Request $request): Response
    {
        $words = mb_substr(trim((string) $request->query('search', '')), 0, 60);
        $page = Customer::query()->when($words !== '', fn ($query) => $query->where('name', 'ilike', '%'.addcslashes($words, '%_\\').'%'))->orderBy('place')->orderBy('name')->orderBy('id')->cursorPaginate(30)->withQueryString();
        $states = Customer::query()->selectRaw('state, count(*) AS n')->groupBy('state')->pluck('n', 'state');

        return Inertia::render('platform/Customers', [
            'customers' => array_map(fn (Customer $one): array => $one->toPage(), $page->items()), 'before' => $page->previousPageUrl(), 'next' => $page->nextPageUrl(), 'search' => $words,
            'states' => $states, 'channels' => Customer::CHANNELS, 'newest' => Release::query()->where('stage', 'all')->orderByDesc('number')->value('version'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['address' => strtolower(trim((string) $request->input('address')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', 'not_regex:/[\x00-\x1f"$`\\\\]/'], 'address' => ['required', 'max:190', 'regex:/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,20}$/', 'unique:platform_customers,address'],
            'country' => ['required', 'string', 'max:60', 'regex:/^[\pL .\'-]+$/u'], 'contact' => 'nullable|string|max:190', 'channel' => ['required', Rule::in(array_keys(Customer::CHANNELS))],
        ], ['name.*' => 'Write the name.', 'address.unique' => 'Another customer has this address.', 'address.*' => 'Write the web address, like farm.example.com.', 'country.*' => 'Write the country.', 'channel.*' => 'Choose when updates come.']);
        [$customer, $code] = $this->customers->add(['name' => $data['name'], 'address' => $data['address'], 'country' => $data['country'], 'contact' => $data['contact'] ?? null, 'channel' => $data['channel']]);

        return redirect("/hq/customers/{$customer->id}")->with('code', $code);
    }

    public function show(Request $request, Customer $customer, ModuleRegistry $registry): Response
    {
        $code = $request->session()->get('code');
        $names = array_map(fn (ModuleManifest $one): string => $one->name, $registry->all());
        $installs = $customer->installs()->orderByDesc('at')->limit(12)->get();
        $versions = Release::whereIn('number', $installs->pluck('number'))->pluck('version', 'number');

        return Inertia::render('platform/Customer', [
            'customer' => [...$customer->toPage(), 'checks' => $customer->facts['checks'] ?? [], 'hold' => $customer->facts['hold'] ?? null, 'modules' => array_values(array_map(fn (string $key): string => $names[$key] ?? $key, $customer->facts['modules'] ?? []))],
            'installs' => $installs->map(fn (Install $one): array => ['id' => $one->id, 'version' => $versions[$one->number] ?? (string) $one->number, 'result' => $one->result, 'why' => $one->why === null ? null : Install::WHY[$one->why] ?? null, 'at' => $one->at->toIso8601String()]),
            'command' => $code === null ? null : 'curl -fsS '.rtrim((string) config('app.url'), '/')."/install/{$code}".' -o tshala.sh && sudo bash tshala.sh', 'channels' => Customer::CHANNELS,
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::in(array_keys(Customer::CHANNELS))], 'contact' => 'nullable|string|max:190']);
        $this->customers->change($customer, $data['channel'], $data['contact'] ?? null);

        return back()->with('notice', 'Saved');
    }

    public function code(Customer $customer): RedirectResponse
    {
        if ($customer->state === 'stopped') {
            throw new Wrong('This customer left.');
        }

        return back()->with('code', $this->customers->code($customer));
    }

    public function stop(Customer $customer): RedirectResponse
    {
        $this->customers->stop($customer);

        return back()->with('notice', 'This customer gets no updates any more');
    }
}
