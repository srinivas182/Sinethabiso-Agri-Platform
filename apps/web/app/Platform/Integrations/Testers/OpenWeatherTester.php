<?php

namespace App\Platform\Integrations\Testers;

use App\Platform\Integrations\HttpTester;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

class OpenWeatherTester extends HttpTester
{
    protected function call(PendingRequest $http, array $credentials): Response
    {
        // One fixed place (Durban) is enough to see if the key works.
        return $http->get('https://api.openweathermap.org/data/2.5/weather', [
            'lat' => -29.86, 'lon' => 31.03, 'appid' => $credentials['api_key'],
        ]);
    }
}
