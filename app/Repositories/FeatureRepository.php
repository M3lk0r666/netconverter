<?php

declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\FeatureDTO;
use App\Models\Feature;
use App\Repositories\Contracts\FeatureRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class FeatureRepository implements FeatureRepositoryInterface
{
    public function all(): Collection
    {
        return Feature::query()->orderBy('category')->orderBy('name')->get();
    }

    public function allActive(): Collection
    {
        return Feature::query()
            ->where('active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get();
    }

    public function findBySlug(string $slug): ?Feature
    {
        return Feature::query()->where('slug', $slug)->first();
    }

    public function byCategory(string $category): Collection
    {
        return Feature::query()
            ->where('category', $category)
            ->where('active', true)
            ->orderBy('name')
            ->get();
    }

    public function supportedByVendor(int $vendorId): Collection
    {
        return Feature::query()
            ->whereHas('vendorFeatures', fn ($q) => $q
                ->where('vendor_id', $vendorId)
                ->where('supported', true)
            )
            ->where('active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get();
    }

    public function unsupportedByVendor(int $vendorId): Collection
    {
        return Feature::query()
            ->whereHas('vendorFeatures', fn ($q) => $q
                ->where('vendor_id', $vendorId)
                ->where('supported', false)
            )
            ->where('active', true)
            ->orderBy('name')
            ->get();
    }

    public function create(FeatureDTO $dto): Feature
    {
        return Feature::create($dto->toArray());
    }

    public function update(Feature $feature, FeatureDTO $dto): Feature
    {
        $feature->update($dto->toArray());

        return $feature->fresh();
    }
}
