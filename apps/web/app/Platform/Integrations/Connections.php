<?php

namespace App\Platform\Integrations;

use App\Platform\History\History;
use Illuminate\Support\Facades\DB;

class Connections
{
    public function __construct(private readonly Catalog $catalog, private readonly History $history) {}

    /**
     * Saves the keys and tests them at once. An empty secret field keeps the secret that is already there.
     *
     * @param  array<string, string|null>  $input
     */
    public function save(Provider $provider, array $input): Connection
    {
        $connection = Connection::firstOrNew(['provider' => $provider->key]);
        $credentials = $connection->exists ? $connection->credentials : [];
        $changed = [];

        foreach ($provider->fields as $field) {
            $value = trim((string) ($input[$field['name']] ?? ''));
            if ($value !== '' && $value !== ($credentials[$field['name']] ?? null)) {
                $credentials[$field['name']] = $value;
                $changed[] = $field['label'];
            }
        }

        DB::transaction(function () use ($connection, $credentials, $provider, $changed): void {
            $connection->fill(['credentials' => $credentials, 'status' => 'untested', 'message' => null])->save();
            $this->history->record('integration.saved', 'integration', $provider->key, $provider->name, null, ['changed fields' => $changed]);
        });

        return $this->test($connection);
    }

    public function test(Connection $connection): Connection
    {
        $tester = $this->catalog->find($connection->provider)?->tester;
        if ($tester === null) {
            return $connection;
        }
        // Outside any transaction: a slow service must never hold the database.
        $result = app($tester)->test($connection->credentials);
        $connection->update([
            'status' => $result->works ? 'works' : 'fails',
            'message' => $result->message,
            'tested_at' => now(),
        ]);

        return $connection;
    }

    public function remove(Provider $provider): void
    {
        DB::transaction(function () use ($provider): void {
            if (Connection::where('provider', $provider->key)->delete() > 0) {
                $this->history->record('integration.removed', 'integration', $provider->key, $provider->name);
            }
        });
    }
}
