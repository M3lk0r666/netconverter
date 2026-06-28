<?php

declare(strict_types=1);

namespace App\Services\Generator;

use App\NetworkModel\NetworkDevice;

/**
 * Contrato para generadores de configuración deterministas por vendor destino.
 *
 * Cada implementación convierte un NetworkDevice (modelo intermedio)
 * en configuración válida de su vendor específico.
 *
 * Principio fundamental:
 *   - NO inventar comandos.
 *   - Si una feature no tiene equivalencia conocida → generar comentario # PENDIENTE
 *   - Si hay restricción crítica → generar comentario # RESTRICCIÓN
 *   - La salida siempre es sintácticamente correcta para el vendor destino.
 *
 * Implementaciones disponibles:
 *   @see ExosConfigGenerator  → extreme-exos
 *   @see ArubaConfigGenerator → aruba-os-cx
 */
interface ConfigGeneratorInterface
{
    /**
     * Genera configuración determinista para el vendor destino.
     *
     * @param NetworkDevice $device  Modelo intermedio del equipo origen.
     * @param array         $context Contexto adicional:
     *                               - 'target_version' (?string)  versión OS destino
     *                               - 'restrictions'  (array)     ConversionRestrictions activas
     *                               - 'rules'         (array)     ConversionRules aplicables
     * @return GenerationResult
     */
    public function generate(NetworkDevice $device, array $context = []): GenerationResult;

    /**
     * Indica si este generador puede manejar el vendor destino indicado.
     *
     * @param string $targetVendorSlug ej: 'extreme-exos', 'aruba-os-cx'
     */
    public function canGenerate(string $targetVendorSlug): bool;

    /**
     * Retorna el slug del vendor destino que maneja este generador.
     */
    public function targetVendor(): string;
}
