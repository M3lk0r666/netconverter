<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\DTOs\VendorDTO;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contrato para acceso a datos de Vendor.
 * Principio ISP: interfaz específica, sin métodos innecesarios.
 */
interface VendorRepositoryInterface
{
    /** Todos los vendors activos */
    public function allActive(): Collection;

    /** Todos incluyendo inactivos */
    public function all(): Collection;

    /** Buscar por slug. Null si no existe. */
    public function findBySlug(string $slug): ?Vendor;

    /** Buscar por ID. Null si no existe. */
    public function findById(int $id): ?Vendor;

    /**
     * Detecta automáticamente el vendor de una configuración
     * usando los detection_patterns registrados.
     */
    public function detectFromConfig(string $rawConfig): ?Vendor;

    public function create(VendorDTO $dto): Vendor;

    public function update(Vendor $vendor, VendorDTO $dto): Vendor;

    public function delete(Vendor $vendor): void;
}
