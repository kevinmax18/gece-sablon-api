<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        if ($this->isSensitiveResponse($request)) {
            $response->headers->set('Cache-Control', 'no-store');
        }

        return $response;
    }

    private function isSensitiveResponse(Request $request): bool
    {
        if ($request->user() !== null || $request->bearerToken() !== null) {
            return true;
        }

        return $request->is(
            'api/login',
            'api/register',
            'api/logout',
            'api/me',
            'api/email/*',
            'api/password/*'
        );
    }
}
