<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\DTOs\VendorCommandDTO;
use App\Models\VendorCommand;
use Illuminate\Database\Eloquent\Collection;

/**
 * Contrato para acceso al diccionario de comandos por vendor.
 */
interface VendorCommandRepositoryInterface
{
    /** Todos los comandos activos de un vendor */
    public function forVendor(int $vendorId): Collection;

    /**
     * Comandos de un vendor para una feature específica.
     * Permite cargar solo la sintaxis relevante para un prompt focalizado.
     */
    public function forVendorAndFeature(int $vendorId, int $featureId): Collection;

    /**
     * Comandos agrupados por feature slug.
     * Formato listo para inyectar en prompt del LLM.
     *
     * @return array<string, array<int, array{intent: string, syntax: string, example: string|null}>>
     */
    public function groupedByFeatureForVendor(string $vendorSlug): array;

    /**
     * Comandos agrupados por feature para un conjunto específico de features.
     * Optimización RAG: solo carga lo necesario para las features detectadas.
     *
     * @param  array<string> $featureSlugs
     * @return array<string, array<int, array{intent: string, syntax: string, example: string|null}>>
     */
    public function forFeaturesAndVendor(string $vendorSlug, array $featureSlugs): array;

    public function create(VendorCommandDTO $dto): VendorCommand;

    public function update(VendorCommand $command, VendorCommandDTO $dto): VendorCommand;

    public function delete(VendorCommand $command): void;

    public function toggleActive(VendorCommand $command): VendorCommand;
}
