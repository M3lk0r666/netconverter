<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Collection;

class CommandEntry extends Model
{
    protected $fillable = [
        'vendor_target',
        'category',
        'intent',
        'command',
        'notes',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    // ---------------------------------------------------------------
    // Labels
    // ---------------------------------------------------------------

    public static function vendorTargets(): array
    {
        return [
            'exos'   => 'Extreme EXOS',
            'nxos'   => 'Cisco NX-OS',
            'ios'    => 'Cisco IOS / IOS-XE',
            'huawei' => 'Huawei VRP',
            'hp'     => 'HP ProCurve / Aruba',
        ];
    }

    public function getVendorTargetLabelAttribute(): string
    {
        return self::vendorTargets()[$this->vendor_target] ?? $this->vendor_target;
    }

    // ---------------------------------------------------------------
    // Query helpers
    // ---------------------------------------------------------------

    /**
     * Devuelve entradas activas para un vendor agrupadas por categoría.
     */
    public static function getForVendor(string $vendor): array
    {
        $entries = static::where('vendor_target', $vendor)
            ->where('active', true)
            ->orderBy('category')
            ->orderBy('id')
            ->get();

        $grouped = [];
        foreach ($entries as $e) {
            $grouped[$e->category][] = [
                'intent'  => $e->intent,
                'command' => $e->command,
                'notes'   => $e->notes,
            ];
        }

        return $grouped;
    }

    /**
     * Devuelve las categorías distintas disponibles para un vendor.
     */
    public static function categoriesFor(string $vendor): array
    {
        return static::where('vendor_target', $vendor)
            ->where('active', true)
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->toArray();
    }
}
