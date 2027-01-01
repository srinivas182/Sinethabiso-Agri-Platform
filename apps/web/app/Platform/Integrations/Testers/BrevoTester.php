<?php

namespace App\Platform\Integrations\Testers;

use App\Platform\Integrations\HttpTester;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

class BrevoTester extends HttpTester
{
    protected function call(PendingRequest $http, array $credentials): Response
    {
        return $http->withHeaders(['api-key' => $credentials['api_key']])->get('https://api.brevo.com/v3/account');
    }
}
