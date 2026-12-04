<?php

namespace App\Console\Commands;

use App\Models\ExternalApiCredential;
use App\Services\CarbonMapperAuthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class AuthenticateCarbonMapper extends Command
{
    protected $signature = 'carbon-mapper:authenticate {--reauthenticate : Replace existing credentials after successful authentication}';

    protected $description = 'Securely initialize Carbon Mapper API credentials';

    public function handle(): int
    {
        if (!$this->option('reauthenticate') && ExternalApiCredential::where(
            'service',
            CarbonMapperAuthService::SERVICE
        )->exists()) {
            $this->error(
                'Carbon Mapper credentials already exist. '
                . 'Existing credentials were not changed.'
            );

            return self::FAILURE;
        }

        if (!$this->input->isInteractive()) {
            $this->error('Interactive terminal input is required.');

            return self::FAILURE;
        }

        $email = $this->ask('Carbon Mapper account email');
        $password = $this->secret('Carbon Mapper account password');

        if (!is_string($email) || trim($email) === ''
            || !is_string($password) || $password === '') {
            $this->error('Email and password are required.');

            return self::FAILURE;
        }

        try {
            $response = Http::acceptJson()
                ->timeout(20)
                ->post(
                    'https://api.carbonmapper.org/api/v1/token/pair',
                    [
                        'email' => trim($email),
                        'password' => $password,
                    ]
                );

            if (!$response->successful()) {
                $this->error(
                    'Carbon Mapper authentication failed (HTTP '
                    . $response->status() . ').'
                );

                return self::FAILURE;
            }

            $access = $response->json('access');
            $refresh = $response->json('refresh');

            if (!is_string($access) || $access === ''
                || !is_string($refresh) || $refresh === '') {
                $this->error(
                    'Carbon Mapper returned an invalid token pair.'
                );

                return self::FAILURE;
            }

            $accessExpiresAt = CarbonMapperAuthService::tokenExpiresAt($access);
            $refreshExpiresAt = CarbonMapperAuthService::tokenExpiresAt($refresh);

            if ($accessExpiresAt === null || $refreshExpiresAt === null
                || $accessExpiresAt->isPast() || $refreshExpiresAt->isPast()) {
                $this->error('Carbon Mapper returned tokens with invalid expiration dates.');

                return self::FAILURE;
            }

            ExternalApiCredential::updateOrCreate(
                ['service' => CarbonMapperAuthService::SERVICE],
                [
                    'access_token' => $access,
                    'refresh_token' => $refresh,
                    'access_token_expires_at' => $accessExpiresAt,
                    'refresh_token_expires_at' => $refreshExpiresAt,
                ]
            );

            $this->info(
                'Carbon Mapper credentials securely saved.'
            );

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            report($exception);

            $this->error(
                'Unable to initialize Carbon Mapper credentials. '
                . 'Check the application logs.'
            );

            return self::FAILURE;
        } finally {
            unset($password);
        }
    }
}
