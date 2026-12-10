<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class CarbonMapperStacService
{
    protected string $baseUrl = 'https://api.carbonmapper.org/api/v1/stac';

    public function __construct(
        protected CarbonMapperAuthService $auth
    ) {
    }

    public function search(array $payload): array
    {
        $token = $this->auth->getAccessToken();

        $send = function (string $accessToken) use ($payload) {
            return Http::withToken($accessToken)
                ->withHeaders([
                    'Accept' => 'application/geo+json',
                    'Content-Type' => 'application/json',
                ])
                ->timeout(30)
                ->post($this->baseUrl . '/search', $payload);
        };

        $response = $send($token);

        if ($response->status() === 401) {
            $token = $this->auth->refreshAccessToken($token);
            $response = $send($token);
        }

        if (! $response->successful()) {
            throw new \RuntimeException(
                'Carbon Mapper STAC error (HTTP ' .
                $response->status() . ').'
            );
        }

        return $response->json();
    }

    /**
     * Follow a pagination link returned by the STAC API.
     */
    public function searchNext(array $link): array
    {
        $url = $link['href'] ?? null;
        $method = strtoupper($link['method'] ?? 'GET');

        if (
            ! $url ||
            ! in_array($method, ['GET', 'POST'], true) ||
            parse_url($url, PHP_URL_SCHEME) !== 'https' ||
            parse_url($url, PHP_URL_HOST) !== 'api.carbonmapper.org'
        ) {
            throw new \RuntimeException(
                'Carbon Mapper returned an invalid pagination link.'
            );
        }

        $options = [];

        if ($method === 'POST') {
            $options['json'] = $link['body'] ?? [];
        }

        $send = function (string $accessToken) use ($method, $url, $options) {
            return Http::withToken($accessToken)
                ->withHeaders([
                    'Accept' => 'application/geo+json',
                    'Content-Type' => 'application/json',
                ])
                ->timeout(30)
                ->send($method, $url, $options);
        };

        $token = $this->auth->getAccessToken();
        $response = $send($token);

        if ($response->status() === 401) {
            $token = $this->auth->refreshAccessToken($token);
            $response = $send($token);
        }

        if (! $response->successful()) {
            throw new \RuntimeException(
                'Carbon Mapper pagination error (HTTP ' .
                $response->status() . ').'
            );
        }

        return $response->json();
    }
}
