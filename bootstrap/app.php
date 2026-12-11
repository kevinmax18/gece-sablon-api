<?php

use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request, \Throwable $e) => $request->is('api/*') || $request->expectsJson());

        $isApi = fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                $errorCodes = [];
                foreach ($e->validator->failed() as $field => $rules) {
                    $codes = [];
                    foreach (array_keys($rules) as $rule) {
                        $codes[] = Str::snake(class_basename((string) $rule));
                    }
                    if ($codes !== []) {
                        $errorCodes[$field] = array_values(array_unique($codes));
                    }
                }

                foreach ($e->errors() as $field => $messages) {
                    if (! isset($errorCodes[$field]) || $errorCodes[$field] === []) {
                        $errorCodes[$field] = ['invalid'];
                    }
                }

                return response()->json([
                    'message'     => $e->getMessage(),
                    'errors'      => $e->errors(),
                    'error_codes' => (object) $errorCodes,
                ], $e->status);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sesi tidak valid atau telah berakhir.',
                ], 401);
            }
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak memiliki akses ke data ini.',
                ], 403);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data tidak ditemukan.',
                ], 404);
            }
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Metode permintaan tidak diizinkan.',
                ], 405);
            }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                $retryAfter = max(1, (int) ($e->getHeaders()['Retry-After'] ?? 60));

                return response()->json([
                    'success' => false,
                    'message' => 'Terlalu banyak percobaan. Coba lagi nanti.',
                    'code' => 'RATE_LIMITED',
                    'retry_after' => $retryAfter,
                ], 429, $e->getHeaders());
            }
        });

        $exceptions->render(function (\Throwable $e, Request $request) use ($isApi) {
            if ($e instanceof HttpResponseException) {
                return $e->getResponse();
            }

            if ($isApi($request) && ! ($e instanceof ValidationException) && ! ($e instanceof HttpExceptionInterface) && ! config('app.debug')) {
                Log::error('Unhandled API exception', [
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                    'method' => $request->method(),
                    'path' => $request->path(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan pada server. Silakan coba lagi nanti.',
                ], 500);
            }
        });
    })->create();
