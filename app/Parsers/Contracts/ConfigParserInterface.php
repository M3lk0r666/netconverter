<?php

declare(strict_types=1);

namespace App\Parsers\Contracts;

use App\NetworkModel\NetworkDevice;

/**
 * Contrato que deben implementar todos los parsers de configuración.
 *
 * Principio SRP: cada parser se ocupa únicamente de un vendor/OS.
 * Principio OCP: agregar soporte a un nuevo vendor = nueva clase, sin tocar existentes.
 */
interface ConfigParserInterface
{
    /**
     * Detecta si una configuración de texto pertenece a este vendor.
     * Se usa en ParserFactory para selección automática.
     */
    public static function detect(string $rawConfig): bool;

    /**
     * Parsea la configuración y retorna el modelo intermedio neutral.
     *
     * @throws \App\Parsers\Exceptions\ParseException si la config no puede procesarse
     */
    public function parse(string $rawConfig): NetworkDevice;

    /**
     * Slug del vendor que maneja este parser.
     * Debe coincidir con Vendor::slug en la DB.
     */
    public function vendorSlug(): string;
}
