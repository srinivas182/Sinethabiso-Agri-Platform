<?php

namespace App\Platform\Integrations\Testers;

use App\Platform\Integrations\HttpTester;
use App\Platform\Integrations\TestResult;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

class KindwiseTester extends HttpTester
{
    protected function call(PendingRequest $http, array $credentials): Response
    {
        // This asks how many credits are left, and costs none.
        return $http->withHeaders(['Api-Key' => $credentials['api_key']])->get('https://crop.kindwise.com/api/v1/usage_info');
    }

    protected function check(Response $response): TestResult
    {
        $left = $response->json('remaining.total');

        return match (true) {
            is_numeric($left) && $left <= 0 => TestResult::works('The key works, but no credits are left. Buy some first.'),
            is_numeric($left) => TestResult::works('The connection works. '.number_format((float) $left, 0, '', ' ').' photos are left.'),
            default => TestResult::works('The connection works.'),
        };
    }
}
