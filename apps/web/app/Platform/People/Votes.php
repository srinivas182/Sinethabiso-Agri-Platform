<?php

namespace App\Platform\People;

use App\Models\User;
use App\Platform\Field\Refused;
use App\Platform\History\History;
use App\Platform\Modules\ModuleManager;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;

/** From an amount on, two different people say yes. Call it inside the transaction of the decision. */
class Votes
{
    public function __construct(private readonly Settings $settings, private readonly Access $access, private readonly History $history, private readonly ModuleManager $modules) {}

    /** From so many cents on. Null: one person is enough. */
    public function twice(): ?int
    {
        $cents = $this->settings->get('yes.twice');

        return $cents === null || ! $this->modules->isOn('approvals') ? null : (int) $cents;
    }

    public function needsTwo(int $cents): bool
    {
        return $this->twice() !== null && $cents >= $this->twice();
    }

    /**
     * Is this yes the last one that is needed?
     *
     * @param  string  $seal  What exactly was agreed to. When that changes, the first yes counts no more.
     */
    public function enough(User $by, string $kind, string $id, string $name, int $cents, string $ability, string $seal = ''): bool
    {
        if (! $this->needsTwo($cents)) {
            return true;
        }
        $seat = $this->access->seats($by, $ability)[0] ?? $by->id;
        $before = DB::table('yes_votes')->where(['kind' => $kind, 'subject_id' => $id, 'seal' => $seal])->lockForUpdate()->get(['seat_id', 'user_id']);
        if ($before->contains(fn (object $one): bool => in_array($one->seat_id, [$seat, $by->id], true) || in_array($one->user_id, [$seat, $by->id], true))) {
            throw new Refused('Your yes is here already. Now another person is needed.');
        }
        DB::table('yes_votes')->insert(['kind' => $kind, 'subject_id' => $id, 'seal' => $seal, 'seat_id' => $seat, 'user_id' => $by->id, 'name' => $by->name, 'created_at' => now()]);
        if ($before->isNotEmpty()) {
            return true;
        }
        $this->history->record('yes.first', $kind, $id, $name, after: ['rand' => round($cents / 100, 2)], actor: $by);

        return false;
    }

    /** @return string|null Who said the first yes */
    public function first(string $kind, string $id, string $seal = ''): ?string
    {
        return DB::table('yes_votes')->where(['kind' => $kind, 'subject_id' => $id, 'seal' => $seal])->orderBy('created_at')->value('name');
    }
}
