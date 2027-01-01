<?php

namespace App\Platform\Integrations\Testers;

use App\Platform\Integrations\HttpTester;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

class TwilioTester extends HttpTester
{
    protected function call(PendingRequest $http, array $credentials): Response
    {
        return $http->withBasicAuth($credentials['account_sid'], $credentials['auth_token'])
            ->get('https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode($credentials['account_sid']).'.json');
    }
}
