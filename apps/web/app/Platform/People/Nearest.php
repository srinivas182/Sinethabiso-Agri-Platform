<?php

namespace App\Platform\People;

use App\Models\User;
use App\Platform\Settings\Settings;
use Illuminate\Database\Query\Builder;

/**
 * For whom something waits: the nearest person above it who may decide and who did not ask for it.
 * After some days the next one above sees it too. So a manager of a nation does not see the small things of each ward.
 */
class Nearest
{
    /** After so many hours the next level sees it. */
    private const HOURS = 48;

    public function __construct(private readonly Access $access, private readonly Roles $roles, private readonly Settings $settings) {}

    public function hours(): int
    {
        return (int) $this->settings->get('yes.hours', self::HOURS);
    }

    /** @param string $table With the columns area_path and created_at. All names here are ours, never input. */
    public function to(Builder $query, User $me, string $ability, string $table, string $asker): Builder
    {
        $mine = $this->access->areaIds($me, $ability);
        if ($mine === []) {
            return $query->whereRaw('false');
        }
        $keys = array_keys(array_filter($this->roles->all(), fn (Role $one): bool => in_array($ability, $one->abilities, true)));
        $list = fn (array $all): string => '{'.implode(',', $all).'}';
        $query->where(function (Builder $one) use ($me, $ability, $table): void {
            foreach ($this->access->where($me, $ability) as $path) {
                $one->orWhere("{$table}.area_path", 'like', $path.'%');
            }
        })->whereNotIn("{$table}.{$asker}", $this->sides($me, $ability));

        return $query->whereRaw("(SELECT near[1] = ANY(?::uuid[]) OR ({$table}.created_at < ? AND near[2] = ANY(?::uuid[])) FROM (
            SELECT array_agg(p.id ORDER BY p.n DESC) AS near FROM unnest(string_to_array(trim(both '/' from {$table}.area_path), '/')::uuid[]) WITH ORDINALITY AS p(id, n)
            WHERE EXISTS (SELECT 1 FROM assignments a JOIN users u ON u.id = a.user_id WHERE a.area_id = p.id AND a.role = ANY(?::text[]) AND (a.ends_on IS NULL OR a.ends_on >= ?) AND u.blocked_at IS NULL AND a.user_id <> {$table}.{$asker})
        ) AS chain)", [$list($mine), now()->subHours($this->hours()), $list($mine), $list($keys), today()->toDateString()]);
    }

    /** @return list<string> Whose questions this person never answers */
    public function sides(User $me, string $ability): array
    {
        $seats = $this->access->seats($me, $ability);

        return array_values(array_unique([$me->id, ...(count($seats) === 1 ? $seats : [])]));
    }
}
