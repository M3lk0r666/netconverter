<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Models\Vendor;

/**
 * DTO inmutable para transferencia de datos de Vendor.
 * Usado por VendorRepository para desacoplar la capa de datos del dominio.
 */
readonly class VendorDTO
{
    public function __construct(
        public string  $slug,
        public string  $name,
        public ?string $osFamily            = null,
        public ?array  $detectionPatterns   = null,
        public bool    $active              = true,
    ) {}

    /**
     * Construye el DTO desde un modelo Eloquent.
     */
    public static function fromModel(Vendor $vendor): self
    {
        return new self(
            slug:              $vendor->slug,
            name:              $vendor->name,
            osFamily:          $vendor->os_family,
            detectionPatterns: $vendor->detection_patterns,
            active:            $vendor->active,
        );
    }

    /**
     * Construye desde un array (request de formulario).
     */
    public static function fromArray(array $data): self
    {
        return new self(
            slug:              $data['slug'],
            name:              $data['name'],
            osFamily:          $data['os_family'] ?? null,
            detectionPatterns: $data['detection_patterns'] ?? null,
            active:            (bool) ($data['active'] ?? true),
        );
    }

    /**
     * Convierte a array para persistencia.
     */
    public function toArray(): array
    {
        return [
            'slug'               => $this->slug,
            'name'               => $this->name,
            'os_family'          => $this->osFamily,
            'detection_patterns' => $this->detectionPatterns,
            'active'             => $this->active,
        ];
    }
}
