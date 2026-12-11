<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $tooManyResponse = function (?string $code = 'RATE_LIMITED', string $message = 'Terlalu banyak percobaan. Coba lagi nanti.') {
            return function (Request $request, array $headers) use ($code, $message) {
                $retryAfter = max(1, (int) ($headers['Retry-After'] ?? 60));
                $payload = [
                    'success' => false,
                    'message' => $message,
                    'retry_after' => $retryAfter,
                ];

                if ($code !== null) {
                    $payload['code'] = $code;
                }

                return response()->json($payload, 429, $headers);
            };
        };

        RateLimiter::for('auth-register', function (Request $request) use ($tooManyResponse) {
            return Limit::perMinute(10)
                ->by('register-ip|'.$request->ip())
                ->response($tooManyResponse());
        });

        RateLimiter::for('auth-login', function (Request $request) use ($tooManyResponse) {
            $email = mb_strtolower(trim((string) $request->input('login', '')));

            return [
                Limit::perMinute(5)
                    ->by('login|'.$email.'|'.$request->ip())
                    ->response($tooManyResponse()),
                Limit::perMinute(20)
                    ->by('login-ip|'.$request->ip())
                    ->response($tooManyResponse()),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request) use ($tooManyResponse) {
            $email = mb_strtolower(trim((string) $request->input('email', '')));

            return [
                Limit::perMinute(5)
                    ->by('verify|'.$email.'|'.$request->ip())
                    ->response($tooManyResponse()),
                Limit::perMinute(20)
                    ->by('verify-ip|'.$request->ip())
                    ->response($tooManyResponse()),
            ];
        });

        RateLimiter::for('otp-reset', function (Request $request) use ($tooManyResponse) {
            $email = mb_strtolower(trim((string) $request->input('email', '')));

            return [
                Limit::perMinute(5)
                    ->by('reset|'.$email.'|'.$request->ip())
                    ->response($tooManyResponse()),
                Limit::perMinute(20)
                    ->by('reset-ip|'.$request->ip())
                    ->response($tooManyResponse()),
            ];
        });

        RateLimiter::for('otp-resend', function (Request $request) use ($tooManyResponse) {
            $email = mb_strtolower(trim((string) $request->input('email', '')));

            return [
                Limit::perMinute(1)
                    ->by('resend-1m|'.$email)
                    ->response($tooManyResponse('OTP_RESEND_TOO_SOON', 'Tunggu sebelum mengirim ulang kode.')),
                Limit::perHour(5)
                    ->by('resend-1h|'.$email)
                    ->response($tooManyResponse()),
                Limit::perMinute(10)
                    ->by('resend-ip|'.$request->ip())
                    ->response($tooManyResponse()),
            ];
        });

        RateLimiter::for('otp-forgot', function (Request $request) use ($tooManyResponse) {
            return Limit::perMinute(10)
                ->by('forgot-ip|'.$request->ip())
                ->response($tooManyResponse());
        });

        RateLimiter::for('api-public', function (Request $request) use ($tooManyResponse) {
            return Limit::perMinute(60)
                ->by('public-ip|'.$request->ip())
                ->response($tooManyResponse());
        });

        RateLimiter::for('api-auth', function (Request $request) use ($tooManyResponse) {
            return Limit::perMinute(120)
                ->by('auth-user|'.($request->user()?->id ?? $request->ip()))
                ->response($tooManyResponse());
        });
    }
}
