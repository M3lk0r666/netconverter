<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Models\VendorCommand;

/**
 * DTO inmutable para transferencia de datos de VendorCommand.
 */
readonly class VendorCommandDTO
{
    public function __construct(
        public int     $vendorId,
        public int     $featureId,
        public string  $intent,
        public string  $syntax,
        public ?string $example    = null,
        public ?string $versionMin = null,
        public ?string $versionMax = null,
        public ?string $notes      = null,
        public bool    $active     = true,
    ) {}

    public static function fromModel(VendorCommand $cmd): self
    {
        return new self(
            vendorId:   $cmd->vendor_id,
            featureId:  $cmd->feature_id,
            intent:     $cmd->intent,
            syntax:     $cmd->syntax,
            example:    $cmd->example,
            versionMin: $cmd->version_min,
            versionMax: $cmd->version_max,
            notes:      $cmd->notes,
            active:     $cmd->active,
        );
    }

    public function toArray(): array
    {
        return [
            'vendor_id'   => $this->vendorId,
            'feature_id'  => $this->featureId,
            'intent'      => $this->intent,
            'syntax'      => $this->syntax,
            'example'     => $this->example,
            'version_min' => $this->versionMin,
            'version_max' => $this->versionMax,
            'notes'       => $this->notes,
            'active'      => $this->active,
        ];
    }
}
