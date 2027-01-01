<?php

namespace App\Platform\Integrations\Testers;

use App\Platform\Integrations\HttpTester;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

class WhatsAppTester extends HttpTester
{
    protected function call(PendingRequest $http, array $credentials): Response
    {
        return $http->withToken($credentials['access_token'])
            ->get('https://graph.facebook.com/v23.0/'.rawurlencode($credentials['phone_number_id']), ['fields' => 'verified_name']);
    }
}
