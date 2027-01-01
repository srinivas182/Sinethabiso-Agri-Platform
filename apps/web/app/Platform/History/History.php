<?php

namespace App\Platform\History;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/** Writes down who changed what. Call it inside the same database transaction as the change. */
class History
{
    /** Values under these names are never written down. */
    private const SECRET = '/pass(word)?|secret|token|api_?key|credential|private/i';

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $action,
        string $subjectType,
        string $subjectId,
        string $subjectName,
        ?array $before = null,
        ?array $after = null,
        ?string $reason = null,
        ?User $actor = null,
    ): HistoryEntry {
        $actor ??= Auth::user();

        return HistoryEntry::create([
            'happened_at' => now(),
            'actor_id' => $actor?->id,
            'actor_name' => $actor instanceof User ? $actor->name : 'The system',
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'subject_name' => $subjectName,
            'before' => $this->withoutSecrets($before),
            'after' => $this->withoutSecrets($after),
            'reason' => $reason,
            'ip_address' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    private function withoutSecrets(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        foreach ($values as $name => $value) {
            if (preg_match(self::SECRET, (string) $name)) {
                $values[$name] = '(hidden)';
            } elseif (is_array($value)) {
                $values[$name] = $this->withoutSecrets($value);
            }
        }

        return $values;
    }
}
