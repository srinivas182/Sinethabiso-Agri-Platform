<?php

namespace Modules\Privacy;

use App\Models\User;
use App\Platform\History\History;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\Privacy\PersonData;
use App\Platform\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Farmers\Farmer;

/** Who answers people about their data. Correcting is for the ward, erasing is for the privacy officer. */
class OfficeController
{
    public function __construct(private readonly Rights $rights, private readonly Access $access, private readonly History $history, private readonly Paper $paper, private readonly PersonData $data) {}

    public function index(Request $request): Response
    {
        $me = $request->user();
        $done = $request->query('show') === 'done';
        $all = $this->seen($me)->when($done, fn ($query) => $query->whereNotIn('state', ['open', 'agreed'])->orderByDesc('created_at')->orderByDesc('id'), fn ($query) => $query->whereIn('state', ['open', 'agreed'])->orderBy('due_on')->orderBy('id'))->cursorPaginate(30)->withQueryString();
        $names = DB::table('farmers')->whereIn('id', array_map(fn (Ask $one): string => $one->farmer_id, $all->items()))->pluck('name', 'id');

        return Inertia::render('privacy/Index', [
            'asks' => array_map(fn (Ask $one): array => [...$one->toPage(), 'name' => $one->isOpen() ? $names[$one->farmer_id] ?? null : null], $all->items()),
            'done' => $done, 'before' => $all->previousPageUrl(), 'next' => $all->nextPageUrl(), 'rights' => $this->can($me), 'officer' => $this->paper->officer(),
            'late' => $this->seen($me)->where('state', 'open')->where('due_on', '<', today())->count(), 'breaches' => $this->can($me)['all'] ? Breach::query()->whereNull('closed_at')->count() : 0,
        ]);
    }

    /** Opening it shows a name, so it is written down. */
    public function show(Request $request, Ask $ask): Response
    {
        $me = $request->user();
        $this->mustSee($me, $ask);
        $farmer = $ask->isOpen() ? Farmer::with('area')->find($ask->farmer_id) : null;
        if ($farmer !== null) {
            $this->history->record('privacy.opened', 'privacy', $ask->id, $ask->number);
        }

        return Inertia::render('privacy/Show', [
            'ask' => $ask->toPage(), 'farmer' => $farmer === null ? null : ['id' => $farmer->id, 'name' => $farmer->name, 'phone' => $farmer->phone, 'ward' => $farmer->area->name, 'page' => $this->access->may($me, 'farmers.see', $farmer->area)],
            'reasons' => $farmer !== null && $ask->kind === 'erase' ? $this->data->reasonsToWait($farmer->id) : [], 'rights' => $this->can($me), 'wait' => Rights::WAIT,
            'parts' => $ask->kind !== 'erase' ? [] : array_values(array_map(fn (array $one): array => ['name' => $one['name'], 'picture' => $one['picture'], 'goes' => $one['goes'], 'stays' => $one['stays'], 'why' => $one['why'], 'years' => $one['years']], $this->data->parts())),
            'own' => $ask->asked_by_id === $me->id && $ask->asked_by !== 'The farmer',
        ]);
    }

    public function answer(Request $request, Ask $ask): RedirectResponse
    {
        $me = $request->user();
        $this->mustSee($me, $ask);
        $data = $request->validate(['what' => ['required', Rule::in(['done', 'refuse', 'erase', 'taken'])], 'answer' => 'required_if:what,done,refuse|nullable|string|min:3|max:500'], ['answer.*' => 'Write one or two sentences. The farmer reads them.']);
        abort_if(in_array($data['what'], ['refuse', 'erase'], true) && ! $this->can($me)['all'], 403);
        $this->try(fn () => match ($data['what']) {
            'done' => $this->rights->done($me, $ask, (string) $data['answer']),
            'refuse' => $this->rights->refuse($me, $ask, (string) $data['answer']),
            'erase' => $this->rights->agreeToErase($me, $ask),
            default => $this->rights->takeBack($me, $ask),
        });

        return redirect('/hq/privacy')->with('notice', $data['what'] === 'erase' ? 'In '.Rights::WAIT.' days it is erased' : 'The farmer sees your answer');
    }

    /** At the desk: the farmer sits there, and wants to see, correct, stop or go. */
    public function farmer(Request $request, Farmer $farmer): Response
    {
        $this->mustHelp($request->user(), $farmer);

        return Inertia::render('privacy/Farmer', [
            'farmer' => ['id' => $farmer->id, 'name' => $farmer->name, 'number' => $farmer->number], 'days' => Rights::DAYS,
            'asks' => Ask::where('farmer_id', $farmer->id)->orderByDesc('created_at')->limit(20)->get()->map(fn (Ask $one): array => $one->toPage()),
        ]);
    }

    public function askFor(Request $request, Farmer $farmer): RedirectResponse
    {
        $this->mustHelp($request->user(), $farmer);
        $data = $request->validate(['kind' => ['required', Rule::in(['correct', 'erase', 'stop'])], 'words' => 'nullable|string|max:500'], ['kind.*' => 'Choose what the farmer wants.']);
        $this->try(fn () => $this->rights->ask($request->user(), $farmer, $data['kind'], $data['words'] ?? null, 'office'));

        return back()->with('notice', 'It is written down');
    }

    /** The paper for a farmer without a phone. */
    public function paper(Request $request, Farmer $farmer): Response
    {
        $this->mustHelp($request->user(), $farmer);
        $ask = $this->rights->ask($request->user(), $farmer, 'see', null, 'office');
        $this->rights->done($request->user(), $ask, 'The farmer got it on paper.');

        return Inertia::render('privacy/Paper', ['name' => $farmer->name, 'number' => $farmer->number, 'paper' => $this->paper->of($farmer, 200), 'back' => "/hq/farmers/{$farmer->id}/rights", 'regulator' => Paper::REGULATOR]);
    }

    /** A lawyer read the words of the four questions and this list. We keep who and when. */
    public function words(Request $request, Settings $settings): RedirectResponse
    {
        $by = $request->validate(['by' => 'required|string|max:120'], ['by.*' => 'Write the name of the lawyer.'])['by'];
        DB::transaction(function () use ($by, $settings): void {
            $this->history->record('privacy.words', 'settings', 'privacy', $by);
            $settings->put('consent.checked', ['by' => $by, 'day' => today()->toDateString()]);
        });

        return back()->with('notice', 'Saved');
    }

    public function outside(Request $request, Outside $outside, Keeps $keeps, Settings $settings): Response
    {
        return Inertia::render('privacy/Outside', ['checked' => $settings->get('consent.checked'), 'services' => $outside->now(all: true), 'keeps' => $keeps->all(), 'rights' => $this->can($request->user())]);
    }

    public function officer(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:80', 'contact' => 'required|string|max:120', 'registered' => 'nullable|string|max:60'], ['name.*' => 'Write the name.', 'contact.*' => 'Write a phone or an email.', 'registered.*' => 'Use fewer letters.']);
        DB::transaction(function () use ($data, $settings): void {
            $this->history->record('privacy.officer', 'settings', 'privacy', $data['name'], $this->paper->officer(), $data);
            $settings->put('privacy.officer', $data);
        });

        return back()->with('notice', 'Saved. Everybody can read it on the page Privacy');
    }

    public function breaches(Request $request): Response
    {
        return Inertia::render('privacy/Breaches', ['breaches' => Breach::query()->orderByRaw('closed_at IS NOT NULL, found_at DESC')->limit(100)->get()->map(fn (Breach $one): array => $one->toPage()), 'kinds' => Breach::DATA, 'rights' => $this->can($request->user())]);
    }

    public function addBreach(Request $request): RedirectResponse
    {
        $data = $request->validate(['title' => 'required|string|max:120', 'what' => 'required|string|max:1000', 'data' => 'required|array|min:1', 'data.*' => [Rule::in(array_keys(Breach::DATA))], 'people' => 'required|string|max:60', 'found_at' => 'required|date|before_or_equal:now'],
            ['title.*' => 'Say it in a few words.', 'what.*' => 'Write what happened.', 'data.*' => 'Choose what kind of data.', 'people.*' => 'About how many people?', 'found_at.*' => 'When did somebody see it?']);
        $breach = DB::transaction(function () use ($data, $request): Breach {
            $breach = Breach::create([...$data, 'data' => array_values($data['data']), 'number' => Rights::number('B'), 'made_by' => $request->user()->name]);
            $this->history->record('breach.added', 'breach', $breach->id, $breach->number, after: ['title' => $breach->title]);

            return $breach;
        });

        return redirect("/hq/privacy/breaches/{$breach->id}");
    }

    public function breach(Request $request, Breach $breach): Response
    {
        return Inertia::render('privacy/Breach', ['breach' => $breach->toPage(), 'officer' => $this->paper->officer(), 'portal' => 'https://eservices.inforegulator.org.za', 'rights' => $this->can($request->user())]);
    }

    public function step(Request $request, Breach $breach, string $step): RedirectResponse
    {
        [$words, $at] = Breach::STEPS[$step] ?? abort(404);
        $data = $request->validate(['words' => 'required|string|min:2|max:'.($step === 'regulator' ? 60 : 1000)], ['words.*' => $step === 'regulator' ? 'Write the number that the portal gave you.' : 'Write one or two sentences.']);
        if ($step === 'learned' && ($breach->regulator_at === null || $breach->told_at === null)) {
            throw ValidationException::withMessages(['words' => 'First tell the regulator and the people.']);
        }
        DB::transaction(function () use ($breach, $words, $at, $data, $step): void {
            $breach->update([$words => $data['words'], $at => $breach->{$at} ?? now()]);
            $this->history->record('breach.step', 'breach', $breach->id, $breach->number, after: ['step' => $step]);
        });

        return back()->with('notice', 'Saved');
    }

    /** @return Builder<Ask> The privacy officer sees all, a ward only what it can put right */
    private function seen(User $me): Builder
    {
        if ($this->can($me)['all']) {
            return Ask::query();
        }

        return Ask::query()->whereIn('kind', ['correct', 'stop'])->where(fn ($query) => Area::below($query, $this->access->where($me, 'farmers.write'), 'privacy_requests.area_path'));
    }

    private function mustSee(User $me, Ask $ask): void
    {
        abort_unless($this->seen($me)->whereKey($ask->id)->exists(), 404);
    }

    private function mustHelp(User $me, Farmer $farmer): void
    {
        abort_unless($farmer->left_at === null && $farmer->merged_into === null && $this->access->may($me, 'farmers.write', $farmer->area), 404);
    }

    /** @return array{all: bool} */
    private function can(User $me): array
    {
        return ['all' => $this->access->may($me, 'privacy.manage')];
    }

    private function try(callable $do): void
    {
        try {
            $do();
        } catch (Wrong $wrong) {
            throw ValidationException::withMessages(['answer' => $wrong->getMessage(), 'words' => $wrong->getMessage()]);
        }
    }
}
