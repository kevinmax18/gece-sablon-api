<?php

namespace App\Services;

use App\Models\DeviceToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FcmSender
{
    private const OAUTH_TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const OAUTH_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const CACHE_TTL_MINUTES = 55;
    private const HTTP_TIMEOUT_SECONDS = 5;
    private const HTTP_CONNECT_TIMEOUT_SECONDS = 3;
    private const ANDROID_TTL = '86400s';

    /** @param array<string, mixed> $data */
    public function sendToUser(int $userId, array $data): void
    {
        try {
            $credentialsPath = config('services.firebase.credentials');
            $projectId = config('services.firebase.project_id');

            if (
                ! is_string($credentialsPath) || $credentialsPath === ''
                || ! is_string($projectId) || $projectId === ''
                || ! is_file($credentialsPath) || ! is_readable($credentialsPath)
            ) {
                return;
            }

            $deviceTokens = DeviceToken::where('user_id', $userId)->get(['id', 'token']);
            if ($deviceTokens->isEmpty()) {
                return;
            }

            $accessToken = $this->getAccessToken($credentialsPath, $projectId);
            if ($accessToken === null) {
                return;
            }

            $stringData = $this->stringifyData($data);
            $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";

            foreach ($deviceTokens as $deviceToken) {
                $this->sendSingle($endpoint, $accessToken, $deviceToken, $stringData);
            }
        } catch (\Throwable $e) {
            Log::warning('FCM send exception', ['error' => $e::class]);
        }
    }

    /** @param array<string, string> $stringData */
    private function sendSingle(
        string $endpoint,
        string $accessToken,
        DeviceToken $deviceToken,
        array $stringData
    ): void {
        try {
            $response = Http::withToken($accessToken)
                ->connectTimeout(self::HTTP_CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::HTTP_TIMEOUT_SECONDS)
                ->post($endpoint, [
                    'message' => [
                        'token' => $deviceToken->token,
                        'data'  => $stringData,
                        'android' => [
                            'priority' => 'HIGH',
                            'ttl'      => self::ANDROID_TTL,
                        ],
                    ],
                ]);

            if ($response->failed()) {
                $status = $response->status();
                Log::warning('FCM send failed', ['status' => $status]);

                if ($this->isInvalidTokenResponse($status, $response->json())) {
                    DeviceToken::whereKey($deviceToken->id)->delete();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('FCM send exception', ['error' => $e::class]);
        }
    }

    private function getAccessToken(string $credentialsPath, string $projectId): ?string
    {
        $cacheKey = 'fcm:access_token:'.md5($projectId);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $raw = @file_get_contents($credentialsPath);
        if ($raw === false) {
            return null;
        }

        $credentials = json_decode($raw, true);
        if (
            ! is_array($credentials)
            || empty($credentials['client_email']) || ! is_string($credentials['client_email'])
            || empty($credentials['private_key']) || ! is_string($credentials['private_key'])
        ) {
            return null;
        }

        $jwt = $this->createJwt($credentials['client_email'], $credentials['private_key']);
        if ($jwt === null) {
            return null;
        }

        $response = Http::asForm()
            ->connectTimeout(self::HTTP_CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::HTTP_TIMEOUT_SECONDS)
            ->post(self::OAUTH_TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ]);

        if ($response->failed()) {
            Log::warning('FCM oauth failed', ['status' => $response->status()]);

            return null;
        }

        $accessToken = $response->json('access_token');
        if (! is_string($accessToken) || $accessToken === '') {
            return null;
        }

        Cache::put($cacheKey, $accessToken, now()->addMinutes(self::CACHE_TTL_MINUTES));

        return $accessToken;
    }

    private function createJwt(string $clientEmail, string $privateKey): ?string
    {
        $now = time();

        $header = $this->base64UrlEncode((string) json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT',
        ]));

        $claims = $this->base64UrlEncode((string) json_encode([
            'iss'   => $clientEmail,
            'scope' => self::OAUTH_SCOPE,
            'aud'   => self::OAUTH_TOKEN_URL,
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]));

        $signingInput = "{$header}.{$claims}";
        $signature = '';

        $signed = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (! $signed) {
            return null;
        }

        return "{$signingInput}.".$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function stringifyData(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }
            $result[(string) $key] = (string) $value;
        }

        return $result;
    }

    private function isInvalidTokenResponse(int $status, mixed $body): bool
    {
        if ($status === 404) {
            return true;
        }

        if (! is_array($body)) {
            return false;
        }

        $error = $body['error'] ?? null;
        if (! is_array($error)) {
            return false;
        }

        if (($error['status'] ?? null) === 'NOT_FOUND') {
            return true;
        }

        $details = $error['details'] ?? [];
        if (is_array($details)) {
            foreach ($details as $detail) {
                if (is_array($detail) && ($detail['errorCode'] ?? null) === 'UNREGISTERED') {
                    return true;
                }
            }
        }

        return false;
    }
}
