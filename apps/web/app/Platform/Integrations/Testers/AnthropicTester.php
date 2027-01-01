<?php

namespace App\Platform\Integrations\Testers;

use App\Platform\Integrations\HttpTester;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

class AnthropicTester extends HttpTester
{
    protected function call(PendingRequest $http, array $credentials): Response
    {
        return $http->withHeaders(['x-api-key' => $credentials['api_key'], 'anthropic-version' => '2023-06-01'])
            ->get('https://api.anthropic.com/v1/models', ['limit' => 1]);
    }
}
