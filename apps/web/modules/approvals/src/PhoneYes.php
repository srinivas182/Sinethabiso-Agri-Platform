<?php

namespace Modules\Approvals;

use App\Models\User;
use App\Platform\Field\SaysNo;
use App\Platform\Field\YesParts;
use Closure;
use Illuminate\Support\Facades\Validator;

/** What waits for a yes, in the field app. Only what needs no six numbers and no large page. */
class PhoneYes
{
    private const KINDS = ['cost', 'weight', 'way', 'message'];

    private const MOST = 15;

    public function __construct(private readonly YesParts $parts) {}

    /** @return array{string, Closure(): mixed} */
    public function news(User $me): array
    {
        $all = [];
        $counts = $this->parts->counts($me);
        foreach (array_intersect_key($this->parts->on(), array_flip(self::KINDS)) as $kind => $one) {
            if (isset($counts[$kind])) {
                $all = [...$all, ...array_map(fn (array $row): array => [
                    'kind' => $kind, 'id' => $row['id'], 'picture' => $row['picture'], 'title' => $row['title'], 'text' => $row['text'], 'cents' => $row['cents'] ?? null, 'at' => $row['at'], 'warn' => $row['warn'] ?? null, 'good' => $row['good'] ?? null, 'photo' => ($row['photo'] ?? null) !== null,
                ], $one->waiting($me, self::MOST))];
            }
        }
        usort($all, fn (array $one, array $other): int => $one['at'] <=> $other['at']);

        return [md5((string) json_encode($all)), fn (): array => $all];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function say(User $me, array $data): array
    {
        $check = Validator::make($data, ['kind' => 'required|in:'.implode(',', self::KINDS), 'id' => 'required|string|max:40', 'yes' => 'required|boolean', 'why' => 'required_if:yes,false|nullable|string|max:200'], Answers::SAY);
        if ($check->fails()) {
            return ['status' => 'refused', 'message' => $check->errors()->first()];
        }
        $clean = $check->validated();
        try {
            ($this->parts->find($clean['kind']) ?? throw new Wrong('This is not there any more.'))->decide($me, $clean['id'], (bool) $clean['yes'], null, $clean['why'] ?? null);
        } catch (SaysNo $no) {
            return ['status' => 'refused', 'message' => $no->getMessage()];
        } finally {
            $this->parts->changed($me);
        }

        return ['status' => 'done'];
    }
}
