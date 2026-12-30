<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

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
        $this->configureRateLimiters();
    }

    private function configureRateLimiters(): void
    {
        $makeResponder = static function (string $message): callable {
            return static function (Request $request, array $headers) use ($message): Response {
                if ($request->expectsJson()) {
                    return response()->json(['message' => $message], 429, $headers);
                }

                return response($message, 429, array_merge($headers, [
                    'Content-Type' => 'text/plain; charset=UTF-8',
                ]));
            };
        };

        $hashedToken = static function (Request $request): string {
            $token = $request->route('token');

            return is_string($token) && $token !== ''
                ? hash('sha256', $token)
                : 'missing';
        };

        RateLimiter::for('student-submit', function (Request $request) use ($makeResponder): array {
            $ip = (string) ($request->ip() ?? 'unknown');
            $sessionKey = $request->hasSession() ? $request->session()->getId() : $ip;
            $responder = $makeResponder(
                'Terlalu banyak percobaan pengajuan dalam waktu singkat. Silakan tunggu sebentar lalu coba lagi.'
            );

            return [
                Limit::perMinute(10)->by("submit-sess:{$sessionKey}|{$ip}")->response($responder),
                Limit::perHour(100)->by("submit-ip:{$ip}")->response($responder),
            ];
        });

        RateLimiter::for('student-portal', function (Request $request) use ($makeResponder): Limit {
            $ip = (string) ($request->ip() ?? 'unknown');

            return Limit::perMinute(60)
                ->by("portal-ip:{$ip}")
                ->response($makeResponder(
                    'Terlalu banyak permintaan ke portal laporan. Silakan tunggu sebentar lalu muat ulang halaman.'
                ));
        });

        RateLimiter::for('student-access-lookup', function (Request $request) use ($makeResponder): array {
            $ip = (string) ($request->ip() ?? 'unknown');
            $sessionKey = $request->hasSession() ? $request->session()->getId() : $ip;
            $responder = $makeResponder(
                'Terlalu banyak percobaan membuka tautan privat dalam waktu singkat. Silakan tunggu sebentar lalu coba lagi.'
            );

            return [
                Limit::perMinute(10)->by("access-sess:{$sessionKey}|{$ip}")->response($responder),
                Limit::perHour(60)->by("access-ip:{$ip}")->response($responder),
            ];
        });

        RateLimiter::for('student-revision', function (Request $request) use ($makeResponder, $hashedToken): array {
            $ip = (string) ($request->ip() ?? 'unknown');
            $tokenHash = $hashedToken($request);
            $responder = $makeResponder(
                'Terlalu banyak percobaan unggah revisi dalam waktu singkat. Silakan tunggu sebentar lalu coba lagi.'
            );

            return [
                Limit::perMinute(6)->by("rev-tok:{$tokenHash}|{$ip}")->response($responder),
                Limit::perHour(60)->by("rev-ip:{$ip}")->response($responder),
            ];
        });

        RateLimiter::for('student-download', function (Request $request) use ($makeResponder, $hashedToken): Limit {
            $ip = (string) ($request->ip() ?? 'unknown');
            $tokenHash = $hashedToken($request);

            return Limit::perMinute(30)
                ->by("dl-tok:{$tokenHash}|{$ip}")
                ->response($makeResponder(
                    'Terlalu banyak permintaan unduhan dokumen. Silakan tunggu sebentar lalu coba lagi.'
                ));
        });
    }
}