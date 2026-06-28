<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\MigrationExample;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Contrato para la base de migraciones validadas.
 * Usado principalmente por el RAG Engine (Sprint 3).
 */
interface MigrationExampleRepositoryInterface
{
    /**
     * Busca los ejemplos más relevantes para RAG.
     * Filtra por par vendor, tipo de equipo y overlap de features.
     *
     * @param  array<string> $featuresDetected
     * @return Collection<int, MigrationExample>
     */
    public function findForRag(
        int    $sourceVendorId,
        int    $targetVendorId,
        string $equipmentType,
        array  $featuresDetected,
        int    $limit = 3
    ): Collection;

    public function findById(int $id): ?MigrationExample;

    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator;

    public function create(array $data): MigrationExample;

    public function update(MigrationExample $example, array $data): MigrationExample;

    public function delete(MigrationExample $example): void;

    public function toggleActive(MigrationExample $example): MigrationExample;
}
