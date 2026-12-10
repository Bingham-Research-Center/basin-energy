<?php

namespace App\Services;

use App\Models\ExternalApiCredential;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class CarbonMapperAuthService
{
    public const SERVICE = 'carbon_mapper';

    private const REFRESH_PATH = '/token/refresh';

    private const TOKEN_EXPIRY_BUFFER_SECONDS = 60;

    private const REFRESH_LOCK_NAME = 'basinenergy_carbon_mapper_refresh';

    private const REFRESH_LOCK_TIMEOUT_SECONDS = 30;


    public static function tokenExpiresAt(string $token): ?\Illuminate\Support\Carbon
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            return null;
        }

        $payload = strtr($parts[1], '-_', '+/');
        $decoded = base64_decode($payload, true);

        if ($decoded === false) {
            return null;
        }

        $claims = json_decode($decoded, true);

        if (! is_array($claims) ||
            ! isset($claims['exp']) ||
            ! is_int($claims['exp']) ||
            $claims['exp'] <= 0) {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::createFromTimestamp(
                $claims['exp']
            );
        } catch (\Throwable $exception) {
            return null;
        }
    }

    private function requestTokenRefresh(string $refreshToken): array
    {
        $baseUrl = rtrim(
            config('services.carbon_mapper.base_url'),
            '/'
        );

        $response = Http::acceptJson()
            ->timeout(20)
            ->post($baseUrl . self::REFRESH_PATH, [
                'refresh' => $refreshToken,
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException(
                'Carbon Mapper authentication renewal failed (HTTP ' .
                $response->status() . ').'
            );
        }

        $tokens = $response->json();

        if (
            ! is_array($tokens) ||
            ! is_string($tokens['access'] ?? null) ||
            trim($tokens['access']) === '' ||
            ! is_string($tokens['refresh'] ?? null) ||
            trim($tokens['refresh']) === ''
        ) {
            throw new \RuntimeException(
                'Carbon Mapper returned an invalid token refresh response.'
            );
        }

        return [
            'access' => $tokens['access'],
            'refresh' => $tokens['refresh'],
        ];
    }

    private function saveRefreshedTokens(
        ExternalApiCredential $credentials,
        array $tokens
    ): void {
        $accessExpiresAt = $this->tokenExpiresAt($tokens['access']);
        $refreshExpiresAt = $this->tokenExpiresAt($tokens['refresh']);

        if ($accessExpiresAt === null || $refreshExpiresAt === null) {
            throw new \RuntimeException(
                'Carbon Mapper returned tokens without valid expiration dates.'
            );
        }

        $credentials->access_token = $tokens['access'];
        $credentials->refresh_token = $tokens['refresh'];
        $credentials->access_token_expires_at = $accessExpiresAt;
        $credentials->refresh_token_expires_at = $refreshExpiresAt;
        $credentials->save();
    }

    protected function acquireRefreshLock(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new \RuntimeException(
                'Carbon Mapper token refresh requires MySQL locking.'
            );
        }

        $result = DB::connection()->selectOne(
            'SELECT GET_LOCK(?, ?) AS acquired',
            [
                self::REFRESH_LOCK_NAME,
                self::REFRESH_LOCK_TIMEOUT_SECONDS,
            ],
            false
        );

        if ((int) ($result->acquired ?? 0) !== 1) {
            throw new \RuntimeException(
                'Could not acquire Carbon Mapper token refresh lock.'
            );
        }
    }

    protected function releaseRefreshLock(): void
    {
        $result = DB::connection()->selectOne(
            'SELECT RELEASE_LOCK(?) AS released',
            [self::REFRESH_LOCK_NAME],
            false
        );

        if ((int) ($result->released ?? 0) !== 1) {
            throw new \RuntimeException(
                'Could not release Carbon Mapper token refresh lock.'
            );
        }
    }

    public function getAccessToken(): string
    {
        $credentials = $this->storedCredentials();

        if ($credentials === null) {
            $legacyToken = config('services.carbon_mapper.token');

            if (! is_string($legacyToken) || trim($legacyToken) === '') {
                throw new \RuntimeException(
                    'Carbon Mapper API credentials are not configured.'
                );
            }

            return $legacyToken;
        }

        if ($this->accessTokenIsValid($credentials)) {
            return $credentials->access_token;
        }

        return $this->refreshAccessToken();
    }

    public function refreshAccessToken(?string $previousToken = null): string
    {
        $this->acquireRefreshLock();

        try {
            $credentials = $this->storedCredentials();

            if ($credentials === null) {
                throw new \RuntimeException(
                    'Carbon Mapper credentials have not been configured.'
                );
            }

            if (
                $this->accessTokenIsValid($credentials) &&
                (
                    $previousToken === null ||
                    $credentials->access_token !== $previousToken
                )
            ) {
                return $credentials->access_token;
            }

            if (
                ! is_string($credentials->refresh_token) ||
                trim($credentials->refresh_token) === ''
            ) {
                throw new \RuntimeException(
                    'Carbon Mapper refresh credentials are unavailable.'
                );
            }

            if (
                $credentials->refresh_token_expires_at !== null &&
                $credentials->refresh_token_expires_at->isPast()
            ) {
                throw new \RuntimeException(
                    'Carbon Mapper refresh credentials have expired.'
                );
            }

            $tokens = $this->requestTokenRefresh(
                $credentials->refresh_token
            );

            $this->saveRefreshedTokens($credentials, $tokens);

            return $tokens['access'];
        } catch (\Throwable $exception) {
            throw $exception;
        } finally {
            try {
                $this->releaseRefreshLock();
            } catch (\Throwable $releaseException) {
                if (isset($exception)) {
                    report($releaseException);
                } else {
                    throw $releaseException;
                }
            }
        }
    }

    private function storedCredentials(): ?ExternalApiCredential
    {
        return ExternalApiCredential::query()
            ->where('service', self::SERVICE)
            ->first();
    }

    private function accessTokenIsValid(ExternalApiCredential $credentials): bool
    {
        if (! is_string($credentials->access_token) ||
            trim($credentials->access_token) === '') {
            return false;
        }

        if ($credentials->access_token_expires_at === null) {
            return false;
        }

        return $credentials->access_token_expires_at->isAfter(
            now()->addSeconds(self::TOKEN_EXPIRY_BUFFER_SECONDS)
        );
    }
}
