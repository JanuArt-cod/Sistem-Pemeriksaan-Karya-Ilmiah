<?php

use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeadersMiddleware::class);

        $middleware->redirectGuestsTo(
            fn (Request $request): ?string => $request->expectsJson() ? null : route('admin.login'),
        );
        $middleware->redirectUsersTo(
            fn (): string => route('admin.dashboard'),
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (PostTooLargeException $exception, Request $request): Response {
            $headers = [
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'DENY',
                'Referrer-Policy' => 'no-referrer',
                'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            ];

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Ukuran file atau data yang dikirim melebihi batas server. Gunakan dokumen berukuran maksimal 20 MB.',
                ], 413, $headers);
            }

            $isAdminArea = $request->is('admin') || $request->is('admin/*');

            return response()->view('errors.413', [
                'maxFileMb' => 20,
                'isAdminArea' => $isAdminArea,
                'backHref' => $isAdminArea ? url('/admin/dashboard') : url('/pengajuan'),
                'backLabel' => $isAdminArea ? 'Kembali ke Panel Admin' : 'Kembali ke Form Pengajuan',
            ], 413, $headers);
        });
    })->create();