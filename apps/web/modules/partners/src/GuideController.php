<?php

namespace Modules\Partners;

use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/** How another program talks to ours. For people on a page, and for programs as OpenAPI. */
class GuideController
{
    public function show(): Response
    {
        return Inertia::render('partners/Guide', ['base' => url('/api/v1/partner'), 'calls' => array_map(fn (array $one): array => ['method' => $one[0], 'path' => $one[1], 'title' => $one[2], 'text' => $one[3], 'may' => $one[4], 'ask' => $one[5], 'answer' => $one[6]], Words::calls())]);
    }

    public function openapi(): JsonResponse
    {
        $paths = [];
        foreach (Words::calls() as [$method, $path, $title, $text, $may, $ask, $answer]) {
            $params = [];
            preg_match_all('/\{(\w+)\}/', $path, $found);
            foreach ($found[1] as $name) {
                $params[] = ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];
            }
            if ($path === '/stock') {
                $params[] = ['name' => 'day', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'format' => 'date']];
            }
            if ($path === '/orders' && $method === 'GET') {
                $params[] = ['name' => 'cursor', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string']];
            }
            if ($path === '/orders' && $method === 'POST') {
                $params[] = ['name' => 'Idempotency-Key', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'minLength' => 8, 'maxLength' => 80]];
            }
            $paths[$path][strtolower($method)] = array_filter([
                'summary' => $title, 'description' => $text.($may === '' ? '' : " Needs the right \"{$may}\"."), 'parameters' => $params,
                'requestBody' => $ask === null ? null : ['required' => true, 'content' => ['application/json' => ['schema' => self::schema($ask), 'example' => $ask]]],
                'responses' => [($method === 'POST' && $path === '/orders' ? '201' : '200') => ['description' => 'OK', 'content' => ['application/json' => ['schema' => self::schema($answer), 'example' => $answer]]], '401' => ['description' => 'The key does not work'], '422' => ['description' => 'Something is missing'], '429' => ['description' => 'Too many calls']],
            ], fn (mixed $one): bool => $one !== null && $one !== []);
        }

        return new JsonResponse([
            'openapi' => '3.1.0', 'info' => ['title' => config('app.name').' for partners', 'version' => '1.0.0', 'description' => 'Read the market, order, and hear what happens. Money is in cents. Days are like 2027-03-06.'],
            'servers' => [['url' => url('/api/v1/partner')]], 'security' => [['key' => []]], 'paths' => $paths, 'components' => ['securitySchemes' => ['key' => ['type' => 'http', 'scheme' => 'bearer']]],
        ]);
    }

    /** @return array<string, mixed> The shape of an example */
    private static function schema(mixed $example): array
    {
        return match (true) {
            is_array($example) && array_is_list($example) => ['type' => 'array', 'items' => $example === [] ? new \stdClass : self::schema($example[0])],
            is_array($example) => ['type' => 'object', 'properties' => array_map(self::schema(...), $example)],
            is_int($example) => ['type' => 'integer'], is_bool($example) => ['type' => 'boolean'], $example === null => ['type' => ['string', 'null']],
            default => ['type' => 'string'],
        };
    }
}
