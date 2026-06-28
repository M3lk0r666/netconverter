<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Models\Feature;

/**
 * DTO inmutable para transferencia de datos de Feature.
 */
readonly class FeatureDTO
{
    public function __construct(
        public string  $slug,
        public string  $name,
        public string  $category,
        public ?string $description = null,
        public bool    $active      = true,
    ) {}

    public static function fromModel(Feature $feature): self
    {
        return new self(
            slug:        $feature->slug,
            name:        $feature->name,
            category:    $feature->category,
            description: $feature->description,
            active:      $feature->active,
        );
    }

    public static function fromArray(array $data): self
    {
        return new self(
            slug:        $data['slug'],
            name:        $data['name'],
            category:    $data['category'],
            description: $data['description'] ?? null,
            active:      (bool) ($data['active'] ?? true),
        );
    }

    public function toArray(): array
    {
        return [
            'slug'        => $this->slug,
            'name'        => $this->name,
            'category'    => $this->category,
            'description' => $this->description,
            'active'      => $this->active,
        ];
    }
}
