<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RedirectIfAdmin;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetTeamUrlDefaults;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'redirect-if-admin' => RedirectIfAdmin::class,
            'staff' => EnsureStaff::class,
            'permission' => PermissionMiddleware::class,
        ]);

        $middleware->append(SecurityHeaders::class);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SetTeamUrlDefaults::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            $status = $response->getStatusCode();

            if ($request->is('api/*') || $request->expectsJson()) {
                return $response;
            }

            if ($status === 419) {
                Inertia::flash('toast', [
                    'type' => 'warning',
                    'message' => 'Sesi Anda kedaluwarsa. Silakan kirim ulang.',
                ]);

                return back();
            }

            // 500 tetap tampil mentah di local/testing agar stack trace terlihat saat debugging
            $niceStatuses = app()->environment(['local', 'testing'])
                ? [403, 404, 422, 429, 503]
                : [403, 404, 422, 429, 500, 503];

            if (in_array($status, $niceStatuses, true)) {
                // Pesan dari abort() (mis. "Form ini sudah diproses.") lebih jelas dari
                // teks umum. Hanya untuk 4xx agar detail error server tidak bocor.
                $message = $exception instanceof HttpExceptionInterface && $status < 500
                    ? ($exception->getMessage() ?: null)
                    : null;

                return Inertia::render('error', ['status' => $status, 'message' => $message])
                    ->toResponse($request)
                    ->setStatusCode($status);
            }

            return $response;
        });
    })->create();
