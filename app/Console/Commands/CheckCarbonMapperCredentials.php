<?php

namespace App\Console\Commands;

use App\Models\ExternalApiCredential;
use App\Services\CarbonMapperAuthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Mail\CarbonMapperCredentialAlert;

class CheckCarbonMapperCredentials extends Command
{
    protected $signature = 'carbon-mapper:check-credentials';

    protected $description = 'Check Carbon Mapper refresh-token expiration and notify administrators';

    public function handle(): int
    {
        $credential = ExternalApiCredential::where(
            'service',
            CarbonMapperAuthService::SERVICE
        )->first();

        if (!$credential || !$credential->refresh_token_expires_at) {
            Log::warning('Carbon Mapper credentials are missing or have no refresh-token expiration.');

            $this->warn('Carbon Mapper credentials are missing or incomplete.');

            return self::SUCCESS;
        }

        $expiresAt = $credential->refresh_token_expires_at;

            if ($expiresAt->greaterThan(now()->addHours(24))) {
            $this->info('Carbon Mapper refresh token is not approaching expiration.');

            return self::SUCCESS;
        }

        $expired = $expiresAt->isPast();

        $message = $expired
            ? 'Carbon Mapper refresh credentials have expired.'
            : 'Carbon Mapper refresh credentials expire within 24 hours.';

        $message .= "\nExpiration: {$expiresAt->toDateTimeString()} UTC";
        $message .= "\nReauthenticate using:";
        $message .= "\nphp artisan carbon-mapper:authenticate --reauthenticate";

        Log::warning($message);

        $this->warn($message);

        $email = config('services.carbon_mapper.alert_email');

        if (!is_string($email) || trim($email) === '') {
            return self::SUCCESS;
        }

        $cacheKey = 'carbon_mapper_credentials_alert_'
           . ($expired ? 'expired_' : 'expiring_')
           . $expiresAt->timestamp;
        if (Cache::has($cacheKey)) {
            return self::SUCCESS;
        }

        try {
            Mail::to($email)->send(
            new CarbonMapperCredentialAlert($message, $expired)
);
            Cache::put($cacheKey, true, now()->addDays(7));

            $this->info('Carbon Mapper credential alert sent.');
        } catch (\Throwable $exception) {
            report($exception);

            $this->error(
                'Unable to send Carbon Mapper credential alert. Check application logs.'
            );

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
