<?php

namespace Modules\FieldApp;

use App\Platform\Field\FieldParts;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Assignment;
use App\Platform\People\Roles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Farmers\Pictures;
use Modules\Farmers\Purpose;

class SyncController
{
    private const PAGE = 500;

    public function __construct(private readonly Access $access, private readonly FieldParts $parts) {}

    /** What the phone wrote down while it had no network. Each piece gets its own answer. */
    public function send(Request $request, Work $work): JsonResponse
    {
        $items = $request->validate([
            'items' => 'required|array|max:50', 'items.*.id' => 'required|uuid', 'items.*.kind' => 'required|string|max:30',
            'items.*.at' => 'nullable|string|max:40', 'items.*.data' => 'present|array',
        ])['items'];
        $raw = $request->input('items');

        return response()->json(['results' => array_map(
            fn (int $n) => $work->do($request->user(), $request->attributes->get('device'), [...$items[$n], 'data' => $raw[$n]['data']]), array_keys($items),
        )]);
    }

    /** What changed since the last time. First the person and the wards, then farmers in pages. */
    public function fetch(Request $request, Roles $roles, Languages $languages): JsonResponse
    {
        $me = $request->user();
        // A trainer sees the farmers of the lesson, and changes nothing about them.
        $write = $this->access->where($me, 'farmers.write');
        $paths = array_values(array_unique(array_merge(...array_map(fn (string $right): array => $this->access->where($me, $right), $this->parts->rights(farmersOnly: true)))));
        [$since, $after] = $this->cursor((string) $request->query('since'));

        $farmers = Farmer::query()->in($paths)->with('area')
            ->when($since !== null, fn ($query) => $query->whereRaw('(updated_at, id) > (?, ?)', [$since, $after]))
            // A new phone does not need to hear who is gone.
            ->when($since === null, fn ($query) => $query->here())
            ->orderBy('updated_at')->orderBy('id')->limit(self::PAGE)->get();
        $more = $farmers->count() === self::PAGE;
        $last = $farmers->last();
        $facts = $this->parts->factsOf($farmers->pluck('id')->all(), $me);
        $wards = Area::query()->where('level', 'ward')->whereNull('closed_at')->where(fn ($query) => Area::below($query, $paths, 'areas.path'))
            ->orderByRaw('length(name), name')->limit(500)->get(['id', 'name']);

        return response()->json([
            'me' => ['name' => $me->name, 'write' => $write !== [], 'roles' => $this->access->of($me)->map(fn (Assignment $one) => ['name' => $roles->find($one->role)?->name, 'area' => $one->area->name])->values()],
            'wards' => $wards->map(fn (Area $ward) => ['id' => $ward->id, 'name' => $ward->name]),
            'packs' => $more ? null : collect($languages->open('farmer'))->mapWithKeys(fn (string $one) => [$one => [
                'name' => Languages::NAMES[$one], 'texts' => $languages->pack($one, 'farmer')['texts'],
            ]]),
            'farmers' => $farmers->map(fn (Farmer $one) => $one->left_at !== null || $one->merged_into !== null ? ['id' => $one->id, 'gone' => true] : [
                'id' => $one->id, 'number' => $one->number, 'name' => $one->name, 'area' => $one->area_id, 'phone' => $one->phone, 'language' => $one->language,
                'farms' => $one->farms, 'adults' => $one->adults, 'children' => $one->children, 'born' => $one->born, 'sex' => $one->sex,
                'face' => $one->face, 'answers' => (object) $one->answers, 'photo' => $one->photo_path !== null, 'place' => $one->latitude !== null, 'idEnd' => $one->id_number === null ? null : substr($one->id_number, -3),
                ...array_map(fn (array $known) => $known[$one->id] ?? null, $facts),
            ]),
            // Lessons, training days and so on, only when they are not what this phone has.
            'news' => $more ? (object) [] : (object) $this->parts->newsFor($me, array_map('strval', array_filter((array) $request->query('has'), 'is_string'))),
            'more' => $more,
            // Two minutes back: a change that was still being saved elsewhere is then not missed. Getting one twice does no harm.
            'since' => $more && $last !== null ? $last->updated_at->toIso8601String().'|'.$last->id : now()->subMinutes(2)->toIso8601String().'|00000000-0000-0000-0000-000000000000',
        ]);
    }

    /** Photos travel alone and last, so that a weak network first brings the work home. */
    public function photo(Request $request, Farmers $farmers, Pictures $pictures, Work $work): JsonResponse
    {
        $data = $request->validate(['id' => 'required|uuid', 'farmer' => 'required_without:about|nullable|string|max:40', 'image' => 'required|string|max:6000000', 'about' => ['nullable', 'string', 'regex:/^[a-z]{1,20}:[0-9A-Za-z-]{10,36}$/']]);
        $done = Action::find($data['id']);
        if ($done !== null) {
            return response()->json(['id' => $done->id, ...($done->user_id === $request->user()->id ? $done->result : ['status' => 'refused', 'message' => 'This was sent by another person.'])]);
        }
        if (($data['about'] ?? null) !== null) {
            return $this->photoOf($request, $data, $pictures);
        }
        $farmer = Str::isUuid($data['farmer']) ? $work->mine($request->user(), $data['farmer']) : null;
        $result = match (true) {
            $farmer === null => ['status' => 'refused', 'message' => 'This farmer is not in your ward any more.'],
            // She may have said no after the photo was taken.
            $farmer->said(Purpose::Photo) !== true => ['status' => 'refused', 'message' => "{$farmer->name} did not say yes to a photo."],
            default => null,
        };
        if ($result === null) {
            $path = $this->keep($data['image'], $pictures);
            $result = $path === null ? ['status' => 'refused', 'message' => 'The photo is broken. Take it again.'] : ['status' => 'done'];
            if ($path !== null) {
                $farmers->keepPhoto($farmer, $path);
            }
        }

        return $this->remember($request, $data['id'], 'farmer.photo', $result);
    }

    /**
     * A photo of something else than a person, like a sick plant. The module that knows it says who may send it.
     *
     * @param  array{id: string, about: string, image: string}  $data
     */
    private function photoOf(Request $request, array $data, Pictures $pictures): JsonResponse
    {
        [$name, $id] = explode(':', $data['about']);
        $keep = $this->parts->photoFor($request->user(), $name, $id);
        $path = $keep === null ? null : $this->keep($data['image'], $pictures, $name.'s', $name === 'cost' ? 1280 : 720);
        if ($keep !== null && $path !== null) {
            $keep($path);
        }

        return $this->remember($request, $data['id'], 'other.photo', $path !== null ? ['status' => 'done'] : ['status' => 'refused', 'message' => $keep === null ? 'This is not there any more.' : 'The photo is broken. Take it again.']);
    }

    /** @param array<string, mixed> $result */
    private function remember(Request $request, string $id, string $kind, array $result): JsonResponse
    {
        DB::table('field_actions')->insertOrIgnore([
            'id' => $id, 'user_id' => $request->user()->id, 'device_id' => $request->attributes->get('device')->id, 'kind' => $kind,
            'status' => $result['status'], 'result' => json_encode($result), 'done_on_phone_at' => now(), 'received_at' => now(),
        ]);

        return response()->json(['id' => $id, ...$result]);
    }

    /** The phone keeps its photos inside the locked database, so they arrive as text and never as a loose file. */
    private function keep(string $image, Pictures $pictures, string $folder = 'farmers', int $longest = 720): ?string
    {
        $bytes = base64_decode($image, true);
        $file = tempnam(sys_get_temp_dir(), 'photo');
        if ($bytes === false || $file === false) {
            return null;
        }
        try {
            file_put_contents($file, $bytes);

            return $pictures->keep(new UploadedFile($file, 'photo.jpg', null, null, true), $folder, $longest);
        } finally {
            @unlink($file);
        }
    }

    /** @return array{Carbon|null, string} */
    private function cursor(string $text): array
    {
        if (! preg_match('/^([0-9T:+.-]{19,35})\|([0-9a-f-]{36})$/', $text, $found)) {
            return [null, ''];
        }
        $at = rescue(fn () => Carbon::parse($found[1]), null, false);

        return [$at, $found[2]];
    }
}
