<?php

declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\VendorDTO;
use App\Models\Vendor;
use App\Repositories\Contracts\VendorRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class VendorRepository implements VendorRepositoryInterface
{
    public function allActive(): Collection
    {
        return Vendor::query()
            ->where('active', true)
            ->orderBy('name')
            ->get();
    }

    public function all(): Collection
    {
        return Vendor::query()->orderBy('name')->get();
    }

    public function findBySlug(string $slug): ?Vendor
    {
        return Vendor::query()->where('slug', $slug)->first();
    }

    public function findById(int $id): ?Vendor
    {
        return Vendor::find($id);
    }

    /**
     * Itera los vendors activos y aplica sus detection_patterns.
     * El primero que coincida se devuelve. Orden de evaluación: slug alfabético.
     */
    public function detectFromConfig(string $rawConfig): ?Vendor
    {
        return $this->allActive()->first(
            fn (Vendor $vendor) => $vendor->matchesConfig($rawConfig)
        );
    }

    public function create(VendorDTO $dto): Vendor
    {
        return Vendor::create($dto->toArray());
    }

    public function update(Vendor $vendor, VendorDTO $dto): Vendor
    {
        $vendor->update($dto->toArray());

        return $vendor->fresh();
    }

    public function delete(Vendor $vendor): void
    {
        $vendor->delete();
    }
}
