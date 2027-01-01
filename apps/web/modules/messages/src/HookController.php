<?php

namespace Modules\Messages;

use App\Platform\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The service tells us what arrived, and what farmers answered. The address holds a secret, because the service signs nothing. */
class HookController
{
    public function __invoke(Request $request, string $secret, Settings $settings): JsonResponse
    {
        $known = $settings->get('messages.hook');
        abort_unless(is_string($known) && hash_equals($known, hash('sha256', $secret)), 404);
        $all = [];
        foreach (array_slice(array_filter((array) $request->json()->all(), 'is_array'), 0, 100) as $one) {
            if (! is_string($one['id'] ?? null) || strlen($one['id']) > 40) {
                continue;
            }
            $all[] = ($one['type'] ?? null) === 'RECEIVED'
                ? ['in', $one['id'], substr((string) ($one['from'] ?? ''), 0, 20), mb_substr((string) ($one['body'] ?? ''), 0, 500)]
                : ['state', $one['id'], (string) ($one['status']['type'] ?? ''), (string) ($one['status']['subtype'] ?? '')];
        }
        if ($all !== []) {
            TakeIn::dispatch($all);
        }

        // At once: the service waits for this answer, and sends everything again when it does not come.
        return response()->json(['taken' => count($all)]);
    }
}
