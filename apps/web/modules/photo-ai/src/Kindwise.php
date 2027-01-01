<?php

namespace Modules\PhotoAi;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Crop.health by Kindwise. See docs/decisions/0004-photo-ai.md why this one. */
class Kindwise implements Eyes
{
    private const URL = 'https://crop.kindwise.com/api/v1';

    /** Of our start crops. The service knows 23 crops, like cassava, coffee and wheat. */
    private const CROPS = ['tomato', 'potato', 'onion', 'maize', 'orange', 'apple', 'banana', 'barley', 'cassava', 'citrus', 'cocoa', 'coffee', 'cotton', 'cucumber', 'eggplant', 'garlic', 'grape', 'rice', 'soybean', 'sugarcane', 'tea', 'tobacco', 'wheat'];

    public function __construct(private readonly string $apiKey) {}

    public function key(): string
    {
        return 'kindwise';
    }

    public function name(): string
    {
        return 'crop.health by Kindwise';
    }

    public function knows(string $crop): bool
    {
        return in_array($crop, self::CROPS, true);
    }

    public function look(string $jpeg): Seen
    {
        // We never ask for the details "treatment" and "description".
        $response = $this->send(fn (PendingRequest $http) => $http->post(self::URL.'/identification', ['images' => [base64_encode($jpeg)], 'similar_images' => false]));
        $result = $response->json('result');
        if (! is_array($result)) {
            throw new CannotLook('The service gave an answer that we cannot read.');
        }
        $suggestions = [];
        foreach (array_slice((array) data_get($result, 'disease.suggestions', []), 0, 3) as $one) {
            $sure = (int) round((float) ($one['probability'] ?? 0) * 100);
            if ($sure >= 5 && is_string($one['name'] ?? null)) {
                $latin = $one['scientific_name'] ?? null;
                $suggestions[] = ['key' => Str::limit((string) ($one['id'] ?? Str::slug($one['name'])), 80, ''), 'name' => Str::ucfirst(Str::limit($one['name'], 80, '')), 'latin' => is_string($latin) && $latin !== $one['name'] ? Str::limit($latin, 80, '') : null, 'sure' => min(100, $sure)];
            }
        }
        $token = $response->json('access_token');

        return new Seen((bool) data_get($result, 'is_plant.binary', true), $suggestions, is_string($token) ? $token : null);
    }

    public function forget(string $token): void
    {
        $this->send(fn (PendingRequest $http) => $http->delete(self::URL.'/identification/'.rawurlencode($token)), gone: true);
    }

    /** @param callable(PendingRequest): Response $call */
    private function send(callable $call, bool $gone = false): Response
    {
        try {
            $response = $call(Http::withHeaders(['Api-Key' => $this->apiKey])->connectTimeout(5)->timeout(40)->withoutRedirecting()->acceptJson());
        } catch (ConnectionException) {
            throw new CannotLook('The service did not answer.', again: true);
        }

        return match (true) {
            // Erased before is erased too.
            $response->successful(), $gone && $response->status() === 404 => $response,
            in_array($response->status(), [401, 403], true) => throw new CannotLook('The service does not accept our key. Tell the person who manages the integrations.'),
            $response->status() === 429 => throw new CannotLook('The service is busy, or the credits are used up.', again: true),
            $response->serverError() => throw new CannotLook('The service has a problem on its side.', again: true),
            default => throw new CannotLook('The service cannot use this photo.'),
        };
    }
}
