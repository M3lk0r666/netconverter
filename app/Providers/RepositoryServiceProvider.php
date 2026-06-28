<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

// Interfaces
use App\Repositories\Contracts\VendorRepositoryInterface;
use App\Repositories\Contracts\FeatureRepositoryInterface;
use App\Repositories\Contracts\VendorCommandRepositoryInterface;
use App\Repositories\Contracts\MigrationExampleRepositoryInterface;

// Implementaciones
use App\Repositories\VendorRepository;
use App\Repositories\FeatureRepository;
use App\Repositories\VendorCommandRepository;
use App\Repositories\MigrationExampleRepository;

/**
 * Registra los bindings Interface → Implementación (Principio DIP).
 * Para cambiar la implementación (ej: Elasticsearch para RAG)
 * solo se modifica este provider, sin tocar Controllers ni Services.
 */
class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * Bindings registrados como singletons para reutilizar
     * la misma instancia en el ciclo de vida de la request.
     */
    public array $singletons = [
        VendorRepositoryInterface::class         => VendorRepository::class,
        FeatureRepositoryInterface::class        => FeatureRepository::class,
        VendorCommandRepositoryInterface::class  => VendorCommandRepository::class,
        MigrationExampleRepositoryInterface::class => MigrationExampleRepository::class,
    ];

    public function register(): void
    {
        // Los bindings se resuelven via $singletons (Laravel lo procesa automáticamente)
    }

    public function boot(): void
    {
        //
    }
}
