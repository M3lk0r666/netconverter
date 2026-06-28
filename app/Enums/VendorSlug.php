<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Slugs canónicos de vendor en NetConverter.
 *
 * ÚNICA FUENTE DE VERDAD para los valores de vendor en:
 *   - Validación del controller
 *   - Parsers (vendorSlug())
 *   - Generadores (vendorSlug())
 *   - Modelo Conversion (labels, scopes)
 *   - Formularios Blade (opciones de select)
 *   - Tests
 *
 * Al añadir un nuevo vendor: agregar el caso aquí y en
 * ParserFactory::$parsers + GeneratorFactory::generators().
 */
enum VendorSlug: string
{
    // ── Origen (parseable) ────────────────────────────────────────
    case CiscoIOS    = 'cisco-ios';
    case CiscoNXOS   = 'cisco-nxos';
    case HuaweiVRP   = 'huawei-vrp';
    case ExtremeEXOS = 'extreme-exos';
    case ArubaOSCX   = 'aruba-oscx';

    /**
     * Etiqueta legible para mostrar en la UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::CiscoIOS    => 'Cisco IOS / IOS-XE',
            self::CiscoNXOS   => 'Cisco NX-OS',
            self::HuaweiVRP   => 'Huawei VRP',
            self::ExtremeEXOS => 'Extreme EXOS',
            self::ArubaOSCX   => 'Aruba OS-CX',
        };
    }

    /**
     * Todos los slugs válidos como array de strings.
     * Útil para las reglas de validación: 'in:' . implode(',', VendorSlug::values())
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Array [slug => label] para construir selects Blade.
     */
    public static function options(): array
    {
        $result = [];
        foreach (self::cases() as $case) {
            $result[$case->value] = $case->label();
        }
        return $result;
    }

    /**
     * Retorna el enum desde un slug, o null si no es válido.
     */
    public static function tryFromSlug(string $slug): ?self
    {
        return self::tryFrom($slug);
    }
}
