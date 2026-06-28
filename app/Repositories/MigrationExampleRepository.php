<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\MigrationExample;
use App\Repositories\Contracts\MigrationExampleRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class MigrationExampleRepository implements MigrationExampleRepositoryInterface
{
    public function findForRag(
        int    $sourceVendorId,
        int    $targetVendorId,
        string $equipmentType,
        array  $featuresDetected,
        int    $limit = 3
    ): Collection {
        return MigrationExample::findForRag(
            $sourceVendorId,
            $targetVendorId,
            $equipmentType,
            $featuresDetected,
            $limit
        );
    }

    public function findById(int $id): ?MigrationExample
    {
        return MigrationExample::find($id);
    }

    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = MigrationExample::query()->with(['sourceVendor', 'targetVendor']);

        if (! empty($filters['source_vendor_id'])) {
            $query->where('source_vendor_id', $filters['source_vendor_id']);
        }

        if (! empty($filters['target_vendor_id'])) {
            $query->where('target_vendor_id', $filters['target_vendor_id']);
        }

        if (! empty($filters['equipment_type'])) {
            $query->where('equipment_type', $filters['equipment_type']);
        }

        if (isset($filters['active'])) {
            $query->where('active', (bool) $filters['active']);
        }

        return $query->orderByDesc('validation_score')
                     ->orderByDesc('created_at')
                     ->paginate($perPage);
    }

    public function create(array $data): MigrationExample
    {
        return MigrationExample::create($data);
    }

    public function update(MigrationExample $example, array $data): MigrationExample
    {
        $example->update($data);

        return $example->fresh(['sourceVendor', 'targetVendor']);
    }

    public function delete(MigrationExample $example): void
    {
        $example->delete();
    }

    public function toggleActive(MigrationExample $example): MigrationExample
    {
        $example->update(['active' => ! $example->active]);

        return $example->fresh();
    }
}
