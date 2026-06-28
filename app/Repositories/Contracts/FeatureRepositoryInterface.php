<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\DTOs\FeatureDTO;
use App\Models\Feature;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contrato para acceso a datos de Feature.
 */
interface FeatureRepositoryInterface
{
    public function all(): Collection;

    public function allActive(): Collection;

    public function findBySlug(string $slug): ?Feature;

    /** Features activas de una categoría concreta */
    public function byCategory(string $category): Collection;

    /**
     * Features que un vendor específico soporta.
     * Útil para filtrar el diccionario antes de construir el prompt.
     */
    public function supportedByVendor(int $vendorId): Collection;

    /**
     * Features NO soportadas en el vendor destino.
     * Usadas para generar advertencias de incompatibilidad.
     */
    public function unsupportedByVendor(int $vendorId): Collection;

    public function create(FeatureDTO $dto): Feature;

    public function update(Feature $feature, FeatureDTO $dto): Feature;
}
