<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReferenceConfig extends Model
{
    protected $fillable = [
        'name',
        'vendor',
        'role',
        'equipment_type',
        'tags',
        'source_config',
        'target_config',
        'notes',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
        'tags'   => 'array',
    ];

    /**
     * Devuelve referencias activas para vendor+role, priorizando las que
     * compartan el mismo equipment_type y/o tags con el contexto de la conversión.
     *
     * @param array $context  ['equipment_type' => 'stack', 'features' => ['lacp','stp']]
     */
    public static function getExamplesFor(
        string $vendor,
        string $role,
        int $limit = 3,
        array $context = []
    ): \Illuminate\Database\Eloquent\Collection {
        $query = static::where('vendor', $vendor)
            ->where('role', $role)
            ->where('active', true);

        // Priorizar por equipment_type si se proporcionó
        $equipmentType = $context['equipment_type'] ?? null;
        if ($equipmentType) {
            $query->orderByRaw("CASE WHEN equipment_type = ? THEN 0 ELSE 1 END", [$equipmentType]);
        }

        $query->orderBy('created_at', 'desc');

        $results = $query->limit($limit * 3)->get(); // traer más para filtrar por tags

        // Si hay features, reordenar por relevancia de tags
        $features = $context['features'] ?? [];
        if (!empty($features)) {
            $results = $results->sortByDesc(function ($ref) use ($features) {
                $tags = $ref->tags ?? [];
                return count(array_intersect($tags, $features));
            });
        }

        return $results->take($limit)->values();
    }

    public function getEquipmentTypeLabelAttribute(): string
    {
        return match ($this->equipment_type) {
            'standalone'   => 'Standalone',
            'stack'        => 'Stack',
            'distribution' => 'Distribución',
            'core'         => 'Core',
            'border'       => 'Border',
            default        => $this->equipment_type ?? 'standalone',
        };
    }

    public function getVendorLabelAttribute(): string
    {
        return match ($this->vendor) {
            'cisco'      => 'Cisco IOS / IOS-XE',
            'cisco-nxos' => 'Cisco NX-OS',
            'huawei'     => 'Huawei VRP',
            'extreme'    => 'Extreme EXOS (origen)',
            'hp'         => 'HP ProCurve / Aruba',
            default      => $this->vendor,
        };
    }

    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            'access'         => 'Acceso',
            'core'           => 'Core',
            'distribution'   => 'Distribución',
            'stack'          => 'Stack de acceso',
            'collapsed-core' => 'Core colapsado',
            default          => $this->role,
        };
    }
}
