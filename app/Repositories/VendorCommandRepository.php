<?php

declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\VendorCommandDTO;
use App\Models\VendorCommand;
use App\Repositories\Contracts\VendorCommandRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class VendorCommandRepository implements VendorCommandRepositoryInterface
{
    public function forVendor(int $vendorId): Collection
    {
        return VendorCommand::query()
            ->where('vendor_id', $vendorId)
            ->where('active', true)
            ->with('feature:id,slug,name,category')
            ->orderBy('feature_id')
            ->get();
    }

    public function forVendorAndFeature(int $vendorId, int $featureId): Collection
    {
        return VendorCommand::query()
            ->where('vendor_id', $vendorId)
            ->where('feature_id', $featureId)
            ->where('active', true)
            ->get();
    }

    public function groupedByFeatureForVendor(string $vendorSlug): array
    {
        return VendorCommand::promptGroupedFor($vendorSlug);
    }

    public function forFeaturesAndVendor(string $vendorSlug, array $featureSlugs): array
    {
        if (empty($featureSlugs)) {
            return $this->groupedByFeatureForVendor($vendorSlug);
        }

        return VendorCommand::query()
            ->active()
            ->forVendor($vendorSlug)
            ->whereHas('feature', fn ($q) => $q->whereIn('slug', $featureSlugs))
            ->with('feature:id,slug,name')
            ->get()
            ->groupBy(fn (VendorCommand $cmd) => $cmd->feature->slug)
            ->map(fn ($cmds) => $cmds->map(fn (VendorCommand $cmd) => [
                'intent'  => $cmd->intent,
                'syntax'  => $cmd->syntax,
                'example' => $cmd->example,
                'notes'   => $cmd->notes,
            ])->values()->all())
            ->all();
    }

    public function create(VendorCommandDTO $dto): VendorCommand
    {
        return VendorCommand::create($dto->toArray());
    }

    public function update(VendorCommand $command, VendorCommandDTO $dto): VendorCommand
    {
        $command->update($dto->toArray());

        return $command->fresh();
    }

    public function delete(VendorCommand $command): void
    {
        $command->delete();
    }

    public function toggleActive(VendorCommand $command): VendorCommand
    {
        $command->update(['active' => ! $command->active]);

        return $command->fresh();
    }
}
