<?php

namespace Modules\Nursery;

use App\Models\User;
use App\Platform\People\Access;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** One job that somebody did, from a page or from a phone. It knows who may do it, and where. */
class Work
{
    public function __construct(private readonly Growing $growing, private readonly Access $access) {}

    /**
     * @param  array<string, mixed>  $data  Clean answers, as Answers gives them
     * @param  mixed  $of  The batch, or the place that got water
     */
    public function do(string $about, User $me, array $data, mixed $of): void
    {
        // A phone that is an hour ahead at midnight writes tomorrow. That is today.
        $day = isset($data['day']) ? Carbon::parse($data['day'])->min(today()) : today();
        if ($about === 'water') {
            $place = Str::isUuid($of) ? Place::with('nursery.area')->whereNull('closed_at')->find($of) : null;
            if ($place === null || ! $this->access->may($me, 'nursery.write', $place->nursery->area)) {
                throw new Wrong('This place is not in your nursery any more.');
            }
            $this->growing->water($me, $place, $day);

            return;
        }
        $batch = Str::isUuid($of) ? Batch::with('nursery.area')->find($of) : null;
        if ($batch === null || ! $this->access->may($me, $about === 'check' ? 'nursery.release' : 'nursery.write', $batch->nursery->area)) {
            throw new Wrong('This batch is not in your nursery any more.');
        }
        match ($about) {
            'sow' => $this->growing->sow($me, $batch, ['lot' => $data['lot'], 'place' => $data['place'], 'trays' => (int) $data['trays']], $day),
            'feed' => $this->growing->feed($me, $batch, $day),
            'spray' => $this->growing->spray($me, $batch, $data['spray'], (int) $data['wait'], $day),
            'count' => $this->growing->count($me, $batch, (int) $data['alive'], $day),
            'move' => $this->growing->move($me, $batch, $data['place'], $day),
            'step' => $this->growing->step($me, $batch, $data['step'], isset($data['alive']) ? (int) $data['alive'] : null, $day),
            'lose' => $this->growing->lose($me, $batch, (int) $data['plants'], $data['reason'], $day),
            'check' => $this->growing->check($me, $batch, ['points' => $data['points'], 'result' => $data['result'], 'note' => $data['note'] ?? null, 'id' => $data['id'] ?? (string) Str::uuid7()]),
            default => throw new Wrong('This phone needs a newer version of the app.'),
        };
    }
}
