<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Relación entre Vendor y Feature.
 * Documenta soporte y limitaciones conocidas por fabricante.
 *
 * @property int         $id
 * @property int         $vendor_id
 * @property int         $feature_id
 * @property bool        $supported
 * @property string|null $limitations
 * @property string|null $notes
 */
class VendorFeature extends Model
{
    protected $fillable = [
        'vendor_id',
        'feature_id',
        'supported',
        'limitations',
        'notes',
    ];

    protected $casts = [
        'supported' => 'boolean',
    ];

    // ─── Relaciones ───────────────────────────────────────────────

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class);
    }

    // ─── Scopes ───────────────────────────────────────────────────

    public function scopeSupported($query)
    {
        return $query->where('supported', true);
    }

    public function scopeUnsupported($query)
    {
        return $query->where('supported', false);
    }
}
