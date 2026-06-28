<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Conversion;
use App\Observers\ConversionObserver;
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
     *
     * Registro de observers:
     *   ConversionObserver → auto-indexa en RAG cuando validated=true
     *
     * Rate limiters:
     *   convert → máximo 3 conversiones por minuto por usuario autenticado
     */
    public function boot(): void
    {
        Conversion::observe(ConversionObserver::class);

        $this->configureRateLimiters();
    }

    private function configureRateLimiters(): void
    {
        RateLimiter::for('convert', function (Request $request) {
            return Limit::perMinute(3)
                ->by($request->user()?->id ?: $request->ip())
                ->response(fn () => response()->json([
                    'success' => false,
                    'message' => 'Demasiadas conversiones. Máximo 3 por minuto. Intenta nuevamente en un momento.',
                ], 429));
        });
    }
}
