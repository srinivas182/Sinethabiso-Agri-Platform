<?php

namespace App\Platform\Integrations\Testers;

use App\Platform\Integrations\HttpTester;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

class PaystackTester extends HttpTester
{
    protected function call(PendingRequest $http, array $credentials): Response
    {
        return $http->withToken($credentials['secret_key'])->get('https://api.paystack.co/balance');
    }
}
