<?php

namespace App\Services;

/**
 * Pre-procesador de configuraciones de red.
 *
 * Elimina bloques y líneas que no aportan valor funcional a la conversión:
 * - Cabeceras de comandos show (timestamped output)
 * - Bloques de certificados / crypto PKI
 * - Bloques de claves RSA / DSA
 * - Líneas de timestamp y uptime
 * - Banners (login, motd, exec)
 * - Líneas de historial de sesión (Cisco AAA accounting)
 * - Comentarios de auditoría y metadatos irrelevantes
 * - Líneas de debug residual
 * - Claves NTP md5
 * - Stanzas de license boot (Cisco)
 * - Bloques de archive / archive log
 */
class ConfigCleanerService
{
    /** Patrones de líneas completas a eliminar (regex sobre cada línea) */
    private array $linePatterns = [
        // Timestamps y headers show
        '/^!Time:\s+/i',
        '/^!Running configuration.*$/i',
        '/^Building configuration\.*/i',
        '/^Current configuration.*$/i',
        '/^Load for five secs:.*$/i',
        '/^Time source is.*$/i',
        '/^\s*!.*Last configuration change.*$/i',
        '/^\s*!.*NVRAM config last updated.*$/i',
        '/^\s*!.*version \d+\.\d+.*$/i',  // versión en comentario
        '/^Cisco IOS Software.*$/i',
        '/^Technical Support.*$/i',
        '/^Copyright.*Cisco.*$/i',
        '/^Compiled.*by.*$/i',

        // NTP authentication keys (contienen secretos)
        '/^\s*ntp authentication-key \d+ md5\s+\S+/i',
        '/^\s*ntp trusted-key/i',
        '/^\s*ntp authenticate/i',

        // Enable secret / passwords en texto plano (se preservan cifrados)
        // NO eliminamos enable secret type 5/9 ya que son relevantes para el análisis

        // Debug / diagnostic residual
        '/^\s*debug\s+/i',
        '/^\s*no debug\s+/i',
        '/^\s*undebug\s+/i',

        // Archive log (metadatos de cambios)
        '/^\s*archive$/i',

        // Líneas vacías múltiples (se normalizarán después)
    ];

    /** Bloques multilinea a eliminar por su delimitador de inicio */
    private array $blockPatterns = [
        // Certificados PKI
        [
            'start' => '/^\s*certificate\s+(self-signed\s+)?\w+/i',
            'end'   => '/^\s*quit\s*$/i',
        ],
        // Crypto PKI trustpoint / certificate chain
        [
            'start' => '/^\s*crypto pki (trustpoint|certificate chain)/i',
            'end'   => '/^!/i',
            'inclusive_end' => true,
        ],
        // RSA / DSA keys
        [
            'start' => '/^\s*crypto key generate/i',
            'end'   => '/^\s*$/i',
        ],
        // Banner login/motd/exec — contienen texto libre sin valor para conversión
        [
            'start'    => '/^\s*banner\s+(login|motd|exec|incoming)\s*(\^C|\^|\S)/i',
            'end_char' => true,  // termina con el mismo carácter delimitador
        ],
        // Bloques archive
        [
            'start' => '/^\s*archive\s*$/i',
            'end'   => '/^!/i',
            'inclusive_end' => true,
        ],
        // License boot (Cisco)
        [
            'start' => '/^\s*license boot module/i',
            'end'   => '/^\s*$/i',
        ],
        // Bloques de dialer (no relevantes para L2/L3 switching)
        // Solo si es explícitamente un bloque dialer sin IP útil
    ];

    /**
     * Punto de entrada principal.
     * Devuelve la configuración limpia + informe de lo eliminado.
     */
    public function clean(string $config): array
    {
        $lines    = explode("\n", str_replace("\r\n", "\n", $config));
        $removed  = [];
        $cleaned  = [];
        $i        = 0;

        while ($i < count($lines)) {
            $line = $lines[$i];

            // ---- Bloques multilinea ----
            $blockRemoved = false;
            foreach ($this->blockPatterns as $block) {
                if (preg_match($block['start'], $line)) {
                    // Banner con carácter delimitador especial
                    if (!empty($block['end_char'])) {
                        preg_match('/banner\s+\S+\s*(\S)/i', $line, $m);
                        $delim = isset($m[1]) ? preg_quote($m[1], '/') : '\^C';
                        $blockLines = [$line];
                        $i++;
                        while ($i < count($lines)) {
                            $blockLines[] = $lines[$i];
                            if (preg_match("/{$delim}/", $lines[$i]) && $i > array_key_first($blockLines)) {
                                $i++;
                                break;
                            }
                            $i++;
                        }
                        $removed[] = ['type' => 'banner', 'lines' => count($blockLines)];
                        $blockRemoved = true;
                        break;
                    }

                    // Bloque estándar con delimitador final
                    $endPattern    = $block['end'];
                    $inclusiveEnd  = $block['inclusive_end'] ?? false;
                    $blockLines    = [$line];
                    $i++;
                    while ($i < count($lines)) {
                        if (preg_match($endPattern, $lines[$i])) {
                            if ($inclusiveEnd) {
                                $blockLines[] = $lines[$i];
                                $i++;
                            }
                            break;
                        }
                        $blockLines[] = $lines[$i];
                        $i++;
                    }
                    $removed[] = ['type' => 'block:' . $block['start'], 'lines' => count($blockLines)];
                    $blockRemoved = true;
                    break;
                }
            }

            if ($blockRemoved) {
                continue;
            }

            // ---- Líneas individuales ----
            $lineRemoved = false;
            foreach ($this->linePatterns as $pattern) {
                if (preg_match($pattern, $line)) {
                    $removed[] = ['type' => 'line', 'content' => rtrim($line)];
                    $lineRemoved = true;
                    break;
                }
            }

            if (!$lineRemoved) {
                $cleaned[] = $line;
            }

            $i++;
        }

        // Normalizar líneas vacías consecutivas (máximo 2)
        $finalLines = [];
        $emptyCount = 0;
        foreach ($cleaned as $line) {
            if (trim($line) === '') {
                $emptyCount++;
                if ($emptyCount <= 2) {
                    $finalLines[] = $line;
                }
            } else {
                $emptyCount = 0;
                $finalLines[] = $line;
            }
        }

        $cleanedConfig = implode("\n", $finalLines);

        // Estadísticas del informe
        $originalLines = count($lines);
        $cleanedLines  = count($finalLines);
        $removedLines  = $originalLines - $cleanedLines;

        $summary = [
            'original_lines' => $originalLines,
            'cleaned_lines'  => $cleanedLines,
            'removed_lines'  => $removedLines,
            'removed_pct'    => $originalLines > 0 ? round(($removedLines / $originalLines) * 100, 1) : 0,
            'removed_items'  => $removed,
        ];

        return [
            'config'  => $cleanedConfig,
            'summary' => $summary,
        ];
    }

    /**
     * Genera un informe legible de qué se eliminó.
     */
    public function buildReport(array $summary): string
    {
        $blocks  = collect($summary['removed_items'])->where('type', '!=', 'line')->count();
        $lines   = collect($summary['removed_items'])->where('type', 'line')->count();

        $report = "Depuración completada:\n";
        $report .= "- Líneas originales: {$summary['original_lines']}\n";
        $report .= "- Líneas después de limpieza: {$summary['cleaned_lines']}\n";
        $report .= "- Líneas eliminadas: {$summary['removed_lines']} ({$summary['removed_pct']}%)\n";

        if ($blocks > 0) {
            $report .= "- Bloques eliminados: {$blocks} (banners, certificados, crypto keys, archive)\n";
        }
        if ($lines > 0) {
            $report .= "- Líneas de metadatos eliminadas: {$lines} (timestamps, headers show, debug)\n";
        }

        return $report;
    }
}
