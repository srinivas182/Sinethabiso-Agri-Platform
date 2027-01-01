<?php

namespace App\Platform\Integrations;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Shared behaviour: short waiting time, no redirects, and errors in plain words without any key in them. */
abstract class HttpTester implements Tester
{
    public function test(array $credentials): TestResult
    {
        try {
            $response = $this->call(
                Http::connectTimeout(5)->timeout(10)->withoutRedirecting()->acceptJson(), $credentials,
            );
        } catch (ConnectionException) {
            return TestResult::fails('The service did not answer. Check the internet connection and try again.');
        }

        return match (true) {
            $response->successful() => $this->check($response),
            in_array($response->status(), [401, 403], true) => TestResult::fails('The service does not accept this key. Copy it again and save.'),
            $response->status() === 404 => TestResult::fails('The service does not know this account or number. Check it and save.'),
            $response->status() === 429 => TestResult::fails('Too many tries. Wait a minute and test again.'),
            $response->serverError() => TestResult::fails('The service has a problem on its side. Try again later.'),
            default => TestResult::fails("The service said no (code {$response->status()}). Check all fields."),
        };
    }

    /** @param array<string, string> $credentials */
    abstract protected function call(PendingRequest $http, array $credentials): Response;

    protected function check(Response $response): TestResult
    {
        return TestResult::works('The connection works.');
    }
}
