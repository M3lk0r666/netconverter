<?php

declare(strict_types=1);

namespace App\Parsers;

use App\NetworkModel\NetworkDevice;
use App\Parsers\Contracts\ConfigParserInterface;
use Illuminate\Support\Facades\Log;

/**
 * Detecta el vendor de una configuración y retorna el parser correcto.
 *
 * Principio OCP: para soportar un nuevo vendor basta con registrar
 * su clase en $parsers — sin modificar esta clase.
 *
 * Orden de detección: de más específico a más genérico.
 * NX-OS debe evaluarse ANTES que IOS, ya que ambos comparten `hostname`.
 */
class ParserFactory
{
    /**
     * Parsers registrados en orden de prioridad de detección.
     *
     * @var class-string<ConfigParserInterface>[]
     */
    protected static array $parsers = [
        CiscoNXOSParser::class,    // NX-OS primero (más específico que IOS)
        CiscoIOSParser::class,     // IOS / IOS-XE
        HuaweiVRPParser::class,    // Huawei VRP
        ExtremeEXOSParser::class,  // Extreme EXOS
        ArubaOSCXParser::class,    // Aruba OS-CX
    ];

    /**
     * Detecta el vendor y parsea la configuración.
     * Si no se detecta ningún vendor, usa el fallback (IOS por su prevalencia).
     *
     * @throws \RuntimeException si no hay parsers registrados
     */
    public static function parse(string $rawConfig): NetworkDevice
    {
        $parser = static::detect($rawConfig);

        Log::info('Parser seleccionado', ['vendor' => $parser->vendorSlug()]);

        return $parser->parse($rawConfig);
    }

    /**
     * Detecta el parser correcto sin parsear aún.
     * Útil para mostrar el vendor detectado en la UI antes de la conversión.
     */
    public static function detect(string $rawConfig): ConfigParserInterface
    {
        foreach (static::$parsers as $parserClass) {
            if ($parserClass::detect($rawConfig)) {
                return new $parserClass();
            }
        }

        // Fallback: CiscoIOS (más común en el contexto del proyecto)
        Log::warning('Vendor no detectado automáticamente, usando fallback CiscoIOS');

        return new CiscoIOSParser();
    }

    /**
     * Detecta solo el slug del vendor sin instanciar el parser completo.
     */
    public static function detectVendorSlug(string $rawConfig): string
    {
        return static::detect($rawConfig)->vendorSlug();
    }

    /**
     * Registra un parser adicional al principio de la lista (mayor prioridad).
     *
     * @param class-string<ConfigParserInterface> $parserClass
     */
    public static function register(string $parserClass): void
    {
        array_unshift(static::$parsers, $parserClass);
    }

    /**
     * Retorna los slugs de todos los vendors soportados.
     *
     * @return string[]
     */
    public static function supportedVendors(): array
    {
        return array_map(
            fn (string $class) => (new $class())->vendorSlug(),
            static::$parsers
        );
    }
}
