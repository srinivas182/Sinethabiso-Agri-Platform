<?php

namespace Modules\FieldApp;

use App\Models\User;
use App\Platform\Field\FieldParts;
use App\Platform\Languages\Languages;
use App\Platform\People\Access;
use App\Platform\People\Area;
use App\Platform\People\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Farmers\Farmer;
use Modules\Farmers\Farmers;
use Modules\Farmers\IdNumber;
use Modules\Farmers\Purpose;

/**
 * Does the work that a phone wrote down, maybe days ago and maybe for the second time.
 *
 * Each piece ends as "done", "refused" (with the reason in plain words) or "conflict" (somebody else
 * changed the same thing, and a person must choose). Nothing disappears without a word.
 */
class Work
{
    private const FIELDS = ['name', 'phone', 'farms', 'adults', 'children', 'born', 'sex', 'face', 'language'];

    public function __construct(private readonly Farmers $farmers, private readonly Access $access, private readonly FieldParts $parts) {}

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function do(User $me, Device $device, array $item): array
    {
        $done = Action::find($item['id']);
        if ($done !== null) {
            return $this->before($me, $done);
        }
        $at = $this->time($item['at'] ?? null);
        try {
            // The work and the note that it is done are saved together, or not at all.
            return DB::transaction(function () use ($me, $device, $item, $at): array {
                $result = match ($item['kind']) {
                    'farmer.add' => $this->add($me, $item['data'], $at),
                    'farmer.answer' => $this->answer($me, $item['data'], $at),
                    'farmer.change' => $this->change($me, $item['data']),
                    default => $this->parts->do($item['kind'], $me, $item['data'], $at) ?? $this->refused('This phone needs a newer version of the app.'),
                };
                Action::create([
                    'id' => $item['id'], 'user_id' => $me->id, 'device_id' => $device->id, 'kind' => $item['kind'],
                    'status' => $result['status'], 'result' => $result, 'done_on_phone_at' => $at, 'received_at' => now(),
                ]);

                return ['id' => $item['id'], ...$result];
            });
        } catch (UniqueConstraintViolationException) {
            // The same message came twice at the same moment, or another phone was a second faster with the same ID number.
            $done = Action::find($item['id']);

            return $done !== null ? $this->before($me, $done) : ['id' => $item['id'], ...$this->refused('A farmer with this ID number is here already.')];
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function add(User $me, array $data, Carbon $at): array
    {
        $check = Validator::make($data, [
            'id' => 'required|uuid', 'name' => 'required|string|max:120', 'area' => 'required|uuid', 'id_number' => 'nullable|string|max:20',
            'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude', 'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
            'answers' => 'array', 'answers.*.answer' => 'required|boolean', 'answers.*.words' => 'required|string|max:600', 'answers.*.at' => 'nullable',
            ...$this->rules(),
        ]);
        if ($check->fails()) {
            return $this->refused($check->errors()->first());
        }
        $ward = Area::find($data['area']);
        if ($ward === null || $ward->level !== 'ward' || ! $this->access->may($me, 'farmers.write', $ward)) {
            return $this->refused('You do not work in this ward any more.');
        }
        if ($ward->closed_at !== null) {
            return $this->refused("{$ward->name} is closed.");
        }
        if (Farmer::whereKey($data['id'])->exists()) {
            return $this->refused('This farmer was sent before.');
        }
        $id = filled($data['id_number'] ?? null) ? IdNumber::clean($data['id_number']) : null;
        if (filled($data['id_number'] ?? null) && $id === null) {
            return $this->refused('The ID number has a mistake.');
        }
        $same = $id === null ? null : Farmer::whereNull('merged_into')->where('id_hash', IdNumber::hash($id))->with('area')->first();
        if ($same !== null) {
            // The name only for somebody who may see that farmer.
            return $this->refused($this->access->may($me, 'farmers.see', $same->area)
                ? "The ID number belongs to {$same->name} in {$same->area->name}." : 'A farmer with this ID number is here already, in another area.');
        }
        $answers = array_intersect_key($data['answers'] ?? [], array_flip(array_column(Purpose::cases(), 'value')));
        $place = ($answers['place']['answer'] ?? false) && isset($data['latitude']);
        $farmer = $this->farmers->add($me, $ward, [
            ...$this->values($data), 'id' => $data['id'], 'name' => trim($data['name']), 'id_number' => $id,
            'latitude' => $place ? $data['latitude'] : null, 'longitude' => $place ? $data['longitude'] : null,
        ]);
        foreach ($answers as $purpose => $one) {
            $this->farmers->answer($me, $farmer, Purpose::from($purpose), (bool) $one['answer'], $one['words'], $this->time($one['at'] ?? null, $at));
        }

        return ['status' => 'done', 'number' => $farmer->number];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function answer(User $me, array $data, Carbon $at): array
    {
        $check = Validator::make($data, ['farmer' => 'required|uuid', 'purpose' => ['required', Rule::enum(Purpose::class)], 'answer' => 'required|boolean', 'words' => 'required|string|max:600']);
        $farmer = $check->fails() ? null : $this->mine($me, $data['farmer']);
        if ($farmer === null) {
            return $this->refused('This farmer is not in your ward any more.');
        }
        $purpose = Purpose::from($data['purpose']);
        $last = $farmer->consents()->where('purpose', $purpose)->orderByDesc('answered_at')->first();
        if ($last !== null && $last->answered_at->gt($at)) {
            // She gave a newer answer, maybe on her own phone. The newest word of the farmer counts.
            return ['status' => 'done', 'note' => 'The farmer gave a newer answer, and that one counts.'];
        }
        $this->farmers->answer($me, $farmer, $purpose, (bool) $data['answer'], $data['words'], $at);

        return ['status' => 'done'];
    }

    /**
     * The phone sends what it saw before ("was") and what it wants ("now"), field by field.
     * Two people who change different things never disturb each other.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function change(User $me, array $data): array
    {
        $now = array_intersect_key((array) ($data['now'] ?? []), array_flip(self::FIELDS));
        $check = Validator::make(['farmer' => $data['farmer'] ?? null, ...$now], ['farmer' => 'required|uuid', ...$this->rules(), ...(array_key_exists('name', $now) ? ['name' => 'required|string|max:120'] : [])]);
        if ($check->fails()) {
            return $this->refused($check->errors()->first());
        }
        $farmer = $this->mine($me, $data['farmer']);
        if ($farmer === null) {
            return $this->refused('This farmer is not in your ward any more.');
        }
        $wanted = $this->values($now, keepEmpty: true);
        $was = (array) ($data['was'] ?? []);
        $other = [];
        foreach ($wanted as $field => $value) {
            $here = $farmer->{$field};
            if ($here != $value && $here != ($was[$field] ?? null)) {
                $other[$field] = $here;
            }
        }
        if ($other !== []) {
            return ['status' => 'conflict', 'message' => 'Somebody else changed this farmer too.', 'here' => $other];
        }
        $this->farmers->change($farmer, $wanted);

        return ['status' => 'done'];
    }

    public function mine(User $me, string $id): ?Farmer
    {
        $farmer = Farmer::query()->whereKey($id)->with('area')->first();
        if ($farmer?->merged_into !== null) {
            $farmer = Farmer::query()->whereKey($farmer->merged_into)->with('area')->first();
        }

        return $farmer !== null && $this->access->may($me, 'farmers.write', $farmer->area) ? $farmer : null;
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'phone' => 'nullable|string|max:30', 'farms' => 'nullable|array', 'farms.*' => [Rule::in(Farmer::FARMS)],
            'adults' => 'nullable|integer|min:0|max:50', 'children' => 'nullable|integer|min:0|max:50', 'born' => 'nullable|integer|min:1900|max:'.now()->year,
            'sex' => 'nullable|in:woman,man', 'face' => 'nullable|integer|min:0|max:'.(Farmer::FACES - 1), 'language' => ['nullable', Rule::in(array_keys(Languages::NAMES))],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function values(array $data, bool $keepEmpty = false): array
    {
        $values = array_intersect_key($data, array_flip(self::FIELDS));
        if (array_key_exists('phone', $values)) {
            $values['phone'] = blank($values['phone']) ? null : Phone::clean($values['phone']);
        }

        return $keepEmpty ? $values : array_filter($values, fn ($value) => $value !== null);
    }

    /** The clock of a phone can be wrong, but work is never done in the future. */
    private function time(mixed $text, ?Carbon $else = null): Carbon
    {
        $at = is_string($text) ? rescue(fn () => Carbon::parse($text), null, false) : null;

        return $at === null || $at->isFuture() || $at->lt(now()->subYear()) ? ($else ?? now()) : $at;
    }

    /** @return array<string, mixed> */
    private function before(User $me, Action $done): array
    {
        return $done->user_id === $me->id ? ['id' => $done->id, ...$done->result] : ['id' => $done->id, ...$this->refused('This was sent by another person.')];
    }

    /** @return array{status: string, message: string} */
    private function refused(string $message): array
    {
        return ['status' => 'refused', 'message' => $message];
    }
}
