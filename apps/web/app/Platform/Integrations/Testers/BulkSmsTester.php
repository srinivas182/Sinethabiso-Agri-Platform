<?php

namespace App\Platform\Integrations\Testers;

use App\Platform\Integrations\HttpTester;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

class BulkSmsTester extends HttpTester
{
    protected function call(PendingRequest $http, array $credentials): Response
    {
        return $http->withBasicAuth($credentials['token_id'], $credentials['token_secret'])->get('https://api.bulksms.com/v1/profile');
    }
}
