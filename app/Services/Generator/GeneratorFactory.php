<?php

declare(strict_types=1);

namespace App\Services\Generator;

use InvalidArgumentException;

/**
 * Factory para resolver el generador de configuración correcto según el vendor destino.
 *
 * Uso:
 *   $generator = GeneratorFactory::make('extreme-exos');
 *   $result    = $generator->generate($networkDevice, $context);
 *
 * Registro de generadores:
 *   Para agregar un nuevo vendor destino:
 *     1. Crear una clase que implemente ConfigGeneratorInterface.
 *     2. Registrarla en el método generators() de esta factory.
 *
 * Vendors destino soportados:
 *   - extreme-exos  → ExosConfigGenerator
 *   - aruba-os-cx   → ArubaConfigGenerator
 */
class GeneratorFactory
{
    /**
     * Retorna el generador apropiado para el vendor destino.
     *
     * @param string $targetVendorSlug Slug del vendor destino (ej: 'extreme-exos')
     * @throws InvalidArgumentException Si no hay generador para el vendor indicado.
     */
    public static function make(string $targetVendorSlug): ConfigGeneratorInterface
    {
        foreach (self::generators() as $generator) {
            if ($generator->canGenerate($targetVendorSlug)) {
                return $generator;
            }
        }

        throw new InvalidArgumentException(
            "No hay generador de configuración disponible para el vendor: {$targetVendorSlug}. "
            . 'Vendors soportados: ' . implode(', ', self::supportedVendors())
        );
    }

    /**
     * Retorna el generador si existe, null si no.
     * Usar cuando el vendor destino no soportado no debe ser un error fatal.
     */
    public static function tryMake(string $targetVendorSlug): ?ConfigGeneratorInterface
    {
        foreach (self::generators() as $generator) {
            if ($generator->canGenerate($targetVendorSlug)) {
                return $generator;
            }
        }
        return null;
    }

    /**
     * ¿Hay un generador disponible para este vendor?
     */
    public static function supports(string $targetVendorSlug): bool
    {
        return in_array($targetVendorSlug, self::supportedVendors(), true);
    }

    /**
     * Lista de vendors destino con generador disponible.
     *
     * @return string[]
     */
    public static function supportedVendors(): array
    {
        return array_map(
            fn (ConfigGeneratorInterface $g) => $g->targetVendor(),
            self::generators()
        );
    }

    /**
     * Instancia todos los generadores registrados.
     * Punto central de registro — agregar nuevos generadores aquí.
     *
     * @return ConfigGeneratorInterface[]
     */
    private static function generators(): array
    {
        return [
            new ExosConfigGenerator(),
            new ArubaConfigGenerator(),
        ];
    }
}
