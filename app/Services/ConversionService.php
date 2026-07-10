<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Conversion;
use App\Models\ReferenceConfig;
use App\NetworkModel\NetworkDevice;
use App\Parsers\ParserFactory;
use App\Services\Audit\MigrationAuditor;
use App\Services\Generator\GeneratorFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ConversionService
{
    public function __construct(
        protected ConnectivityService $connectivity,
        protected DictionaryService   $dictionary,
        protected RagService          $rag,
        protected ConversionValidator $validator,
        protected MigrationAuditor    $auditor,
    ) {}

    /**
     * Punto de entrada principal.
     * Detecta el proveedor disponible y delega la conversión.
     *
     * @param array $context  Contexto pre-conversión del wizard:
     *   [
     *     'equipment_type' => 'standalone'|'stack'|'distribution'|'core',
     *     'features'       => ['lacp','stp','ospf','vrrp', ...],
     *     'stack_size'     => 2,          // si es stack
     *     'target_version' => '31.x',     // versión EXOS destino
     *   ]
     * @return array{result: string, notes: string, provider: string, model: string}
     */
    public function convert(
        string  $sourceConfig,
        string  $vendor,
        string  $role,
        ?string $extraNotes = '',
        array   $context    = []
    ): array {
        $extraNotes = $extraNotes ?? '';
        $provider   = $this->connectivity->resolveProvider();

        // ── FASE 1 & 2: Parser → Modelo Intermedio ───────────────
        $networkDevice   = null;
        $intermediateJson = null;
        $featuresDetected = [];
        $detectedVendorSlug = $vendor;

        try {
            $networkDevice      = ParserFactory::parse($sourceConfig);
            $detectedVendorSlug = $networkDevice->detectedVendor ?: $vendor;
            $featuresDetected   = $networkDevice->detectedFeatures();
            $intermediateJson   = $networkDevice->toArray();

            Log::info('Parser completado', [
                'vendor'   => $detectedVendorSlug,
                'role'     => $networkDevice->role,
                'features' => $featuresDetected,
                'vlans'    => count($networkDevice->vlans),
                'ifaces'   => count($networkDevice->interfaces),
            ]);
        } catch (\Throwable $e) {
            // El parser falló — continuar sin modelo intermedio (graceful degradation)
            Log::warning('Parser falló, continuando sin modelo intermedio', [
                'error' => $e->getMessage(),
            ]);
        }

        // Si el parser infirió el rol, usarlo; sino mantener el del wizard
        if ($networkDevice && $networkDevice->role !== 'access') {
            $role = $networkDevice->role;
        }

        // Determinar features activas y vendor destino
        $features     = ! empty($featuresDetected) ? $featuresDetected : ($context['features'] ?? []);
        $targetVendor = $context['target_vendor'] ?? 'extreme-exos';
        $targetVersion = $context['target_version'] ?? null;

        // ── FASE 3: DictionaryService — equivalencias y reglas ───
        $dictContext = $this->dictionary->buildConversionContext(
            sourceVendorSlug: $detectedVendorSlug,
            targetVendorSlug: $targetVendor,
            detectedFeatures: $features,
            device:           $networkDevice,
            targetOsVersion:  $targetVersion
        );
        $dictText = $this->dictionary->formatForPrompt($dictContext);
        Log::info('DictionaryService contexto construido', $this->dictionary->summarize($dictContext));

        // ── FASE 4: RagService — ejemplos similares validados ────
        //
        // Recuperación semántica por similitud coseno sobre el corpus de
        // conversiones validadas. Si no hay corpus, devuelve ''.
        $ragBlock = $this->rag->buildRagContext(
            device:           $networkDevice,
            sourceVendorSlug: $detectedVendorSlug,
            targetVendorSlug: $targetVendor,
            context:          $context
        );

        // ── FASE 5: GeneratorFactory — config base determinista ───
        //
        // Genera configuración válida para el vendor destino a partir del
        // modelo intermedio usando reglas conocidas y validadas.
        // El LLM recibe esta base y la completa/refina (no la reemplaza).
        //
        // Si el vendor destino no tiene generador, $generatorBlock queda ''.
        $generationResult = null;
        $generatorBlock   = '';

        if ($networkDevice !== null) {
            try {
                $generator = GeneratorFactory::tryMake($targetVendor);

                if ($generator !== null) {
                    $generationResult = $generator->generate($networkDevice, [
                        'target_version' => $targetVersion,
                        'restrictions'   => $dictContext['restrictions'] ?? [],
                    ]);
                    $generatorBlock = $generationResult->toLlmBlock();

                    Log::info('ConfigGenerator completado', $generationResult->toSummary());
                }
            } catch (\Throwable $e) {
                Log::warning('ConfigGenerator falló — continuando sin config base', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // ── FASES 6: LLM ─────────────────────────────────────────
        $result = match ($provider) {
            'anthropic' => $this->convertViaAnthropic(
                $sourceConfig, $vendor, $role, $extraNotes,
                $ragBlock, $dictText, $context, $networkDevice, $generatorBlock
            ),
            default => $this->convertViaOllama(
                $sourceConfig, $vendor, $role, $extraNotes,
                $ragBlock, $dictText, $context, $networkDevice, $generatorBlock
            ),
        };

        // ── FASE 7: ConversionValidator ───────────────────────────
        //
        // Compara features del origen contra la config generada.
        // Reporta cobertura y features faltantes.
        // Nunca rompe el flujo (errores capturados silenciosamente).
        if ($networkDevice !== null && ! empty($result['result'])) {
            try {
                $validationResult = $this->validator->validate(
                    source:          $networkDevice,
                    generatedConfig: $result['result'],
                    targetVendor:    $targetVendor,
                    baseResult:      $generationResult,
                );

                $result['validation']        = $validationResult->toArray();
                $result['validation_report'] = $validationResult->toReportBlock();

                Log::info('Validación completada', [
                    'coverage'  => $validationResult->coveragePercent() . '%',
                    'severity'  => $validationResult->severity(),
                    'missing'   => $validationResult->missingFromOutput,
                ]);
            } catch (\Throwable $e) {
                Log::warning('Validación falló', ['error' => $e->getMessage()]);
                $result['validation']        = null;
                $result['validation_report'] = null;
            }
        }

        // ── FASE 8: MigrationAuditor ──────────────────────────────
        //
        // Auditoría funcional: compara modelo origen vs config destino.
        // Evalúa VLANs, Interfaces, Trunks, LACP, STP, Routing, ACLs, VRFs, Servicios.
        // Genera hallazgos, riesgos y porcentaje de equivalencia ponderado.
        // Nunca rompe el flujo — errores capturados silenciosamente.
        if ($networkDevice !== null && ! empty($result['result'])) {
            try {
                $auditReport = $this->auditor->audit(
                    source:            $networkDevice,
                    destinationConfig: $result['result'],
                    targetVendor:      $targetVendor,
                    sourceVendor:      $detectedVendorSlug,
                );

                $result['audit_report'] = $auditReport->toArray();
                $result['audit_text']   = $auditReport->toTextReport();

                Log::info('Auditoría de migración completada', [
                    'equivalence'  => $auditReport->equivalencePercent . '%',
                    'risk_level'   => $auditReport->riskLevel,
                    'critical'     => $auditReport->criticalCount(),
                    'warnings'     => $auditReport->warningCount(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('MigrationAuditor falló', ['error' => $e->getMessage()]);
                $result['audit_report'] = null;
                $result['audit_text']   = null;
            }
        }

        // Añadir datos del pipeline al resultado para persistencia
        $result['intermediate_model']  = $intermediateJson;
        $result['features_detected']   = $featuresDetected;
        $result['vendor_slug']         = $detectedVendorSlug;
        $result['generator_summary']   = $generationResult?->toSummary();

        return $result;
    }

    // -------------------------------------------------------------------------
    // Proveedores
    // -------------------------------------------------------------------------

    protected function convertViaAnthropic(
        string $config, string $vendor, string $role, string $notes,
        string $ragBlock = '', string $dictText = '', array $context = [],
        ?NetworkDevice $networkDevice = null, string $generatorBlock = ''
    ): array {
        $response = Http::withHeaders([
            'x-api-key'         => config('netconverter.anthropic_api_key'),
            'anthropic-version' => '2023-06-01',
            'Content-Type'      => 'application/json',
        ])->timeout(120)->post('https://api.anthropic.com/v1/messages', [
            'model'      => config('netconverter.anthropic_model'),
            'max_tokens' => 4096,
            'system'     => $this->buildSystemPrompt(),
            'messages'   => [
                ['role' => 'user', 'content' => $this->buildUserPrompt(
                    $config, $vendor, $role, $notes, $ragBlock, $dictText, $context, $networkDevice, $generatorBlock
                )],
            ],
        ]);

        if ($response->failed()) {
            Log::error('Anthropic API error', ['status' => $response->status(), 'body' => $response->body()]);
            throw new \RuntimeException('Error al conectar con la API de Anthropic: ' . $response->status());
        }

        $raw = collect($response->json('content'))->pluck('text')->implode('');

        return $this->parseRawOutput($raw, 'anthropic', config('netconverter.anthropic_model'));
    }

    protected function convertViaOllama(
        string $config, string $vendor, string $role, string $notes,
        string $ragBlock = '', string $dictText = '', array $context = [],
        ?NetworkDevice $networkDevice = null, string $generatorBlock = ''
    ): array {
        $baseUrl = rtrim(config('netconverter.ollama_base_url'), '/');
        $model   = config('netconverter.ollama_model');

        $response = Http::timeout(300)->post("{$baseUrl}/api/chat", [
            'model'  => $model,
            'stream' => false,
            'messages' => [
                ['role' => 'system',  'content' => $this->buildSystemPrompt()],
                ['role' => 'user',    'content' => $this->buildUserPrompt(
                    $config, $vendor, $role, $notes, $ragBlock, $dictText, $context, $networkDevice, $generatorBlock
                )],
            ],
        ]);

        if ($response->failed()) {
            Log::error('Ollama error', ['status' => $response->status(), 'body' => $response->body()]);
            throw new \RuntimeException('Error al conectar con Ollama local. ¿Está corriendo el servicio?');
        }

        $raw = $response->json('message.content') ?? '';

        return $this->parseRawOutput($raw, 'ollama', $model);
    }

    // -------------------------------------------------------------------------
    // Prompts
    // -------------------------------------------------------------------------

    protected function buildSystemPrompt(): string
    {
        return <<<'PROMPT'
Eres un experto en redes con más de 15 años de experiencia en migración y conversión de configuraciones de switches de distintos fabricantes.

Dominas en profundidad:
- Cisco IOS, IOS-XE y NX-OS
- Huawei VRP (Versatile Routing Platform)
- Aruba OS-CX
- Extreme Networks EXOS (versiones 22.x en adelante)

Tu tarea es convertir configuraciones de red al fabricante destino indicado, generando comandos válidos, completos y listos para aplicar.

REGLAS ESTRICTAS:
1. Tu respuesta debe comenzar DIRECTAMENTE con el primer comando o comentario (#).
   PROHIBIDO escribir texto introductorio, análisis previo, tablas markdown, bullets o encabezados
   antes de la configuración. Todo análisis interno debe hacerse mentalmente — NO lo escribas.
2. Usa # para comentarios y para separar secciones lógicas.
3. Si un parámetro no tiene equivalente directo en el destino, inclúyelo como:
   # PENDIENTE: <descripción del parámetro sin mapeo directo>
4. Si el DICCIONARIO DE CONOCIMIENTO incluye una RESTRICCIÓN CRÍTICA para una feature detectada,
   NO generes esa configuración — en su lugar añade:
   # RESTRICCIÓN: <título de la restricción>
   # <descripción breve>
   # Workaround: <si existe>
5. Respeta FIELMENTE la configuración original: VLANs, nombres, IPs, protocolos, SNMP, usuarios.
6. Al final del bloque agrega obligatoriamente:
   # === NOTAS DE CONVERSIÓN ===
   con advertencias, diferencias importantes y puntos a revisar antes de aplicar.
7. Utiliza el DICCIONARIO DE CONOCIMIENTO inyectado en el prompt como fuente primaria de sintaxis y reglas.
   Las reglas del diccionario tienen mayor prioridad que tu conocimiento interno.
8. El MODELO INTERMEDIO JSON es la fuente de verdad semántica. La configuración de texto es referencia secundaria.

SINTAXIS EXOS OBLIGATORIA — errores comunes que debes evitar:

VLANs (SIEMPRE con comillas en el nombre):
  CORRECTO:   create vlan "USUARIOS" tag 100
  INCORRECTO: create vlan USUARIOS tag 100

Asignación de puertos a VLANs (NUNCA uses "configure ports X mode access"):
  CORRECTO:   configure vlan "USUARIOS" add ports 1,2,3 untagged
  CORRECTO:   configure vlan "USUARIOS" add ports 23,24 tagged
  INCORRECTO: configure ports 1 mode access vlan USUARIOS   ← este comando NO existe en EXOS

SVI con IP (siempre nombre entre comillas, máscara en notación CIDR o dotted):
  CORRECTO:   configure vlan "GESTION" ipaddress 10.0.3.10/24
  CORRECTO:   configure vlan "GESTION" ipaddress 10.0.3.10 255.255.255.0
  INCORRECTO: configure vlan GESTION ipaddress ...          ← falta comillas

LACP / Link Aggregation (sintaxis completa obligatoria):
  CORRECTO:   enable sharing 1:23 grouping 1:23,1:24 algorithm address-based L3 lacp
  INCORRECTO: enable sharing 1:23 group 1 lacp              ← "group" no es la keyword correcta

MSTP (región siempre entre comillas):
  CORRECTO:   configure mstp region "REGION-PLANTA"
  INCORRECTO: configure mstp region REGION-PLANTA
PROMPT;
    }

    /**
     * Construye el prompt de usuario para el LLM.
     *
     * Orden de bloques (prioridad descendente para el LLM):
     *   1. Contexto del equipo destino (wizard)
     *   2. Modelo intermedio JSON (fuente de verdad semántica)
     *   3. Diccionario de conocimiento (reglas + restricciones + equivalencias)
     *   4. Bloque RAG (ejemplos similares validados por el ingeniero)
     *   5. Notas adicionales del ingeniero
     *   6. Configuración original a convertir
     */
    protected function buildUserPrompt(
        string $config, string $vendor, string $role, string $notes,
        string $ragBlock = '', string $dictText = '', array $context = [],
        ?NetworkDevice $networkDevice = null, string $generatorBlock = ''
    ): string {
        // Usa VendorSlug como fuente de verdad; fallback al propio slug si no se reconoce.
        $vendorNames = array_combine(
            \App\Enums\VendorSlug::values(),
            array_map(fn ($s) => \App\Enums\VendorSlug::from($s)->label(), \App\Enums\VendorSlug::values())
        );

        $roleNames = [
            'access'          => 'Acceso',
            'core'            => 'Core',
            'distribution'    => 'Distribución',
            'stack'           => 'Stack de acceso',
            'collapsed-core'  => 'Core colapsado',
            'datacenter'      => 'Datacenter',
            'border'          => 'Border/Edge',
        ];

        $vendorLabel = $vendorNames[$vendor] ?? $vendor;
        $roleLabel   = $roleNames[$role]   ?? $role;

        // Bloque de contexto pre-conversión (wizard)
        $contextBlock = '';
        if (! empty($context)) {
            $equipmentType = $context['equipment_type'] ?? 'standalone';
            $features      = $context['features'] ?? [];
            $stackSize     = $context['stack_size'] ?? null;
            $targetVersion = $context['target_version'] ?? null;

            $contextBlock  = "\n=== CONTEXTO DEL EQUIPO DESTINO ===\n";
            $contextBlock .= "Tipo de equipo: " . strtoupper($equipmentType);
            if ($equipmentType === 'stack' && $stackSize) {
                $contextBlock .= " ({$stackSize} unidades en stack)";
            }
            $contextBlock .= "\n";
            if ($targetVersion) {
                $contextBlock .= "Versión destino: {$targetVersion}\n";
            }
            if (! empty($features)) {
                $contextBlock .= "Features a convertir: " . implode(', ', $features) . "\n";
            }
            if ($equipmentType === 'stack') {
                $contextBlock .= "IMPORTANTE: Usar formato slot:puerto para todos los puertos (ej: 1:1, 2:24).\n";
            }
            $contextBlock .= "=== FIN DEL CONTEXTO ===\n";
        }

        // Bloque del diccionario de conocimiento (DictionaryService)
        $dictBlock = $dictText ? "\n{$dictText}\n" : '';

        // Bloque RAG: ya formateado por RagService::buildRagContext()
        // RagService devuelve '' si no hay corpus o similitud insuficiente
        $ragBlockFormatted = $ragBlock ? "\n{$ragBlock}\n" : '';

        // Bloque del generador determinista (ConfigGenerator)
        // Contiene la config base ya generada + features pendientes y bloqueadas
        $generatorBlockFormatted = $generatorBlock ? "\n{$generatorBlock}\n" : '';

        $notesBlock = $notes ? "\nContexto adicional del ingeniero:\n{$notes}\n" : '';

        // ── Bloque del modelo intermedio (resultado del parser) ───
        $intermediateBlock = '';
        if ($networkDevice !== null) {
            $summary = $networkDevice->summary();
            $intermediateBlock  = "\n=== MODELO INTERMEDIO (análisis semántico del parser) ===\n";
            $intermediateBlock .= "Hostname:     {$summary['hostname']}\n";
            $intermediateBlock .= "Rol inferido: {$summary['role']}\n";
            $intermediateBlock .= "VLANs:        {$summary['vlan_count']}\n";
            $intermediateBlock .= "Puertos acceso: {$summary['access_ports']} | Trunk: {$summary['trunk_ports']} | SVIs: {$summary['svi_count']}\n";
            $intermediateBlock .= "LAG grupos:   {$summary['lag_groups']}\n";
            $intermediateBlock .= "Rutas:        {$summary['routes']}\n";
            $intermediateBlock .= "Features detectadas: " . implode(', ', $summary['features']) . "\n";
            $intermediateBlock .= "Servicios:    " . implode(', ', $summary['services']) . "\n";

            // JSON completo del modelo intermedio (limitado para no inflar el prompt)
            $modelJson = $networkDevice->toJson(pretty: true);
            $jsonLines = explode("\n", $modelJson);
            // Limitar a 150 líneas para mantener el prompt manejable
            if (count($jsonLines) > 150) {
                $jsonLines = array_slice($jsonLines, 0, 150);
                $jsonLines[] = '  ... (truncado) ...';
                $jsonLines[] = '}';
            }
            $intermediateBlock .= "\nModelo JSON:\n```json\n" . implode("\n", $jsonLines) . "\n```\n";
            $intermediateBlock .= "=== FIN DEL MODELO INTERMEDIO ===\n";
        }

        $targetVendorLabel = $context['target_vendor_label'] ?? 'Extreme EXOS';

        return <<<PROMPT
Convierte la siguiente configuración de {$vendorLabel} (rol: {$roleLabel}) a {$targetVendorLabel}.
{$contextBlock}{$intermediateBlock}{$dictBlock}{$ragBlockFormatted}{$generatorBlockFormatted}{$notesBlock}
CONFIGURACIÓN ORIGINAL A CONVERTIR:
```
{$config}
```

Instrucciones de prioridad:
1. Usa el MODELO INTERMEDIO JSON como fuente de verdad semántica.
2. Aplica las REGLAS y RESTRICCIONES del DICCIONARIO DE CONOCIMIENTO.
3. Si hay CONFIGURACIÓN BASE GENERADA: úsala como punto de partida obligatorio.
   - NO elimines ni dupliques comandos ya generados.
   - Completa los items marcados como PENDIENTE si tienes contexto suficiente.
   - Mantén los comentarios de RESTRICCIÓN tal cual.
4. La configuración de texto original es referencia secundaria para detalles no capturados por el parser.
5. Genera la configuración {$targetVendorLabel} completa, respetando todos los parámetros del equipo origen.
PROMPT;
    }

    // -------------------------------------------------------------------------
    // Utilidades
    // -------------------------------------------------------------------------

    /**
     * Separa el bloque de comandos de la sección de notas de conversión
     * y aplica post-procesamiento al resultado EXOS.
     */
    protected function parseRawOutput(string $raw, string $provider, string $model): array
    {
        // Limpiar bloques de código markdown si el modelo los añade
        $raw = preg_replace('/```[a-z]*\n?/i', '', $raw);
        $raw = str_replace('```', '', $raw);
        $raw = trim($raw);

        // ── Extraer solo el bloque de configuración final ─────────────────────
        // El LLM a veces antepone un análisis en markdown antes de la config.
        // Buscamos el marcador de inicio de la config real (varias variantes).
        $preamble      = '';   // análisis previo del LLM — se moverá a notas
        $configMarkers = [
            // Marcadores clásicos (prompts originales)
            'CONFIGURACIÓN FINAL EN FORMATO EXOS',
            'CONFIGURACION FINAL EN FORMATO EXOS',
            'CONFIGURACIÓN FINAL EXOS',
            'CONFIGURACION FINAL EXOS',
            '# === CONFIGURACIÓN DEL SISTEMA ===',
            '# === CONFIGURACION DEL SISTEMA ===',
            // Marcadores de modelos nuevos (qwen3, deepseek, llama3)
            'CONFIGURACIÓN FINAL:',
            'CONFIGURACION FINAL:',
            '🔧 CONFIGURACIÓN FINAL',
            '🔧 CONFIGURACION FINAL',
            '🔧 CONFIGURATION FINAL',
            'CONFIGURACIÓN BASE GENERADA',
            'CONFIGURACION BASE GENERADA',
            '✅ CONFIGURACIÓN',
            '✅ CONFIGURACION',
        ];

        foreach ($configMarkers as $marker) {
            // Busca el marcador ya sea como comentario (#) o como encabezado markdown (###)
            $pattern = '/(#+\s*[^\n]*?)?' . preg_quote($marker, '/') . '/iu';
            if (preg_match($pattern, $raw, $m, PREG_OFFSET_CAPTURE)) {
                $offset   = $m[0][1];
                $preamble = trim(substr($raw, 0, $offset));
                $raw      = trim(substr($raw, $offset));
                break;
            }
        }

        // Fallback: si ningún marcador de sección coincidió, buscar la primera
        // línea que sea un comando EXOS real (configure, create, enable, disable)
        if ($preamble === '' && preg_match('/\n(configure |create vlan|enable ssh|disable telnet)/i', $raw, $m, PREG_OFFSET_CAPTURE)) {
            $offset   = $m[0][1];
            // Solo separar si hay texto previo significativo (> 80 chars)
            if ($offset > 80) {
                $preamble = trim(substr($raw, 0, $offset));
                $raw      = trim(substr($raw, $offset + 1)); // +1 salta el \n
            }
        }

        // ── Separar notas de conversión del bloque de comandos ────────────────
        // Primero intenta el marcador canónico EXOS
        $notesMarker = '# === NOTAS DE CONVERSIÓN ===';
        $notesPos    = stripos($raw, $notesMarker);

        // Si no hay marcador canónico, busca variantes que el LLM usa.
        // NOTA: '---' se excluye — aparece entre secciones y parte el output incorrectamente.
        if ($notesPos === false) {
            $altMarkers = [
                '## ⚠️ NOTAS',
                '## ⚠ NOTAS',
                '## NOTAS IMPORTANTES',
                '### NOTAS IMPORTANTES',
                '⚠️ NOTAS IMPORTANTES',
                '### Notas adicionales',
                '### NOTAS ADICIONALES',
                '## Notas',
                '## NOTAS',
            ];
            foreach ($altMarkers as $alt) {
                $pos = stripos($raw, $alt);
                if ($pos !== false) {
                    $notesPos    = $pos;
                    $notesMarker = $alt;
                    break;
                }
            }
        }

        if ($notesPos !== false) {
            $result = trim(substr($raw, 0, $notesPos));
            $notes  = trim(substr($raw, $notesPos + strlen($notesMarker)));
        } else {
            $result = $raw;
            $notes  = '';
        }

        // Post-procesamiento: separar comentarios inline de los comandos
        $result = $this->fixInlineComments($result);

        // ── Combinar preámbulo de análisis + notas de conversión ─────────────
        // El preámbulo (análisis LLM antes de la config) se mueve al panel de
        // notas para que el ingeniero pueda consultarlo sin contaminar el RAG.
        if ($preamble !== '') {
            $analysisBlock = "=== ANÁLISIS DEL MODELO (generado automáticamente) ===\n\n" . $preamble;
            $notes = $notes !== ''
                ? $analysisBlock . "\n\n=== NOTAS DE CONVERSIÓN ===\n\n" . $notes
                : $analysisBlock;
        }

        return compact('result', 'notes', 'provider', 'model');
    }

    /**
     * En EXOS el símbolo # solo es válido al inicio de una línea.
     * Este método detecta "comando # comentario" y lo convierte en:
     *   # comentario
     *   comando
     *
     * Se excluyen las líneas que ya empiezan con # (son comentarios puros).
     */
    protected function fixInlineComments(string $config): string
    {
        $lines  = explode("\n", $config);
        $output = [];

        foreach ($lines as $line) {
            $trimmed = rtrim($line);

            // Línea vacía o ya es un comentario puro → pasar tal cual
            if ($trimmed === '' || str_starts_with(ltrim($trimmed), '#')) {
                $output[] = $trimmed;
                continue;
            }

            // Buscar # inline que no esté dentro de una cadena con comillas
            // Patrón: texto_sin_comillas # comentario
            // Evitar falsos positivos con direcciones que no llevan #
            if (preg_match('/^([^#"\']+?)\s+#\s+(.+)$/', $trimmed, $m)) {
                $command = rtrim($m[1]);
                $comment = trim($m[2]);
                // Solo separar si el comentario parece descriptivo (> 3 chars)
                if (strlen($comment) > 3) {
                    $output[] = "# {$comment}";
                    $output[] = $command;
                    continue;
                }
            }

            $output[] = $trimmed;
        }

        return implode("\n", $output);
    }
}
