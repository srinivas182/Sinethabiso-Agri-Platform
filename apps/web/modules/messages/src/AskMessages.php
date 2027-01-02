<?php

namespace Modules\Messages;

use App\Models\User;
use App\Platform\Field\Asks;
use App\Platform\People\Nearest;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AskMessages implements Asks
{
    public function __construct(private readonly Messages $messages, private readonly Nearest $nearest) {}

    private function query(User $me): Builder
    {
        return $this->nearest->to(DB::table('messages')->where('messages.state', 'asks')->whereNotNull('made_by_id'), $me, 'messages.write', 'messages', 'made_by_id');
    }

    public function count(User $me): int
    {
        return DB::query()->fromSub($this->query($me)->select('messages.id')->limit(100), 'x')->count();
    }

    public function waiting(User $me, int $most): array
    {
        return array_values(Message::query()->with('area')->whereIn('id', $this->query($me)->orderBy('created_at')->limit($most)->pluck('id'))->orderBy('created_at')->get()->map(fn (Message $one): array => [
            'id' => $one->id, 'picture' => 'mic', 'title' => "SMS to {$one->people} farmers in {$one->area->name}", 'text' => "By {$one->made_by}", 'at' => $one->created_at->toIso8601String(), 'good' => $one->texts['en'] ?? '',
            'warn' => $one->urgent ? 'It is urgent and goes out at once, also at night.' : null,
        ])->all());
    }

    public function decide(User $me, string $id, bool $yes, ?string $code, ?string $why): string
    {
        $message = (Str::isUuid($id) ? Message::find($id) : null) ?? throw new Wrong('This is not there any more.');
        $this->messages->check($me, $message, $yes, $why);

        return $yes ? 'The message goes out' : 'The message stays here';
    }

    public function late(Carbon $before): iterable
    {
        foreach (DB::table('messages')->where('state', 'asks')->where('created_at', '<', $before)->groupBy('area_id')->selectRaw('area_id, count(*) AS n')->get() as $one) {
            yield ['area' => $one->area_id, 'n' => (int) $one->n, 'right' => 'messages.write'];
        }
    }

    public function photo(User $me, string $id): ?string
    {
        return null;
    }
}
