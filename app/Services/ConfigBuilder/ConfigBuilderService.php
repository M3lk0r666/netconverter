<?php

declare(strict_types=1);

namespace App\Services\ConfigBuilder;

use App\Services\ConnectivityService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Orquesta la generación de configuración desde cero.
 *
 * Utiliza el mismo pipeline LLM que ConversionService pero con
 * prompts específicos de generación (no de traducción).
 */
class ConfigBuilderService
{
    public function __construct(
        protected ConnectivityService      $connectivity,
        protected ConfigBuilderPromptService $promptService,
    ) {}

    /**
     * Genera la configuración EXOS a partir del form_data.
     *
     * @return array{result: string, notes: string, provider: string, model: string}
     */
    public function generate(array $formData): array
    {
        $provider   = $this->connectivity->resolveProvider();
        $userPrompt = $this->promptService->buildPrompt($formData);

        return match ($provider) {
            'anthropic' => $this->generateViaAnthropic($userPrompt),
            default     => $this->generateViaOllama($userPrompt),
        };
    }

    // ─── LLM Backends ────────────────────────────────────────────

    private function generateViaAnthropic(string $userPrompt): array
    {
        $systemPrompt = $this->buildSystemPrompt();

        $response = Http::withHeaders([
            'x-api-key'         => config('netconverter.anthropic_api_key'),
            'anthropic-version' => '2023-06-01',
            'Content-Type'      => 'application/json',
        ])->timeout(120)->post('https://api.anthropic.com/v1/messages', [
            'model'      => config('netconverter.anthropic_model'),
            'max_tokens' => 4096,
            'system'     => $systemPrompt,
            'messages'   => [
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ]);

        if ($response->failed()) {
            Log::error('ConfigBuilder Anthropic error', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
            throw new \RuntimeException('Error al conectar con Anthropic: ' . $response->status());
        }

        $raw = collect($response->json('content'))->pluck('text')->implode('');

        return $this->parseRawOutput($raw, 'anthropic', config('netconverter.anthropic_model'));
    }

    private function generateViaOllama(string $userPrompt): array
    {
        $baseUrl = rtrim(config('netconverter.ollama_base_url'), '/');
        $model   = config('netconverter.ollama_model');

        $response = Http::timeout(300)->post("{$baseUrl}/api/chat", [
            'model'    => $model,
            'stream'   => false,
            'messages' => [
                ['role' => 'system', 'content' => $this->buildSystemPrompt()],
                ['role' => 'user',   'content' => $userPrompt],
            ],
        ]);

        if ($response->failed()) {
            Log::error('ConfigBuilder Ollama error', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
            throw new \RuntimeException('Error al conectar con Ollama. ¿Está corriendo el servicio?');
        }

        $raw = $response->json('message.content') ?? '';

        return $this->parseRawOutput($raw, 'ollama', $model);
    }

    // ─── System Prompt ───────────────────────────────────────────

    private function buildSystemPrompt(): string
    {
        return <<<'SYS'
Eres un experto en Extreme Networks EXOS con más de 15 años de experiencia configurando switches de la familia X450, X460, X670 y X870.

Tu tarea es GENERAR configuraciones EXOS completas y listas para implementar en producción.

REGLAS ABSOLUTAS:
1. Tu respuesta comienza DIRECTAMENTE con el primer comando. PROHIBIDO escribir introducción, análisis ni texto antes de la configuración.
2. NUNCA inventes valores. Usa SOLO los datos que te proporcionan.
3. Sintaxis EXOS obligatoria:
   - Crear VLAN:     create vlan "NOMBRE" tag ID
   - Puertos trunk:  configure vlan "NOMBRE" add ports X tagged
   - Puertos acceso: configure vlan "NOMBRE" add ports X untagged
   - IP en VLAN:     configure vlan "NOMBRE" ipaddress X.X.X.X MASCARA
   - IP forwarding:  enable ipforwarding vlan "NOMBRE"
   - Default route:  configure iproute add default X.X.X.X
   - Usuario:        configure account USERNAME PASSWORD
   - SSH2:           enable ssh2
   - Telnet:         disable telnet
   - Web HTTP:       disable web http
   - SNTP primario:  configure sntp-client primary X.X.X.X vr VR-Default
   - Syslog:         configure syslog add X.X.X.X:514 vr VR-Default local0
   - PoE off:        disable inline-power ports X
   - STP:            enable stpd s0 / disable stpd s0
4. Incluye los comentarios de sección: # Module xxx configuration.
5. Al final coloca exactamente: # === NOTAS DE CONVERSIÓN === seguido de observaciones.
SYS;
    }

    // ─── Post-procesamiento ───────────────────────────────────────

    private function parseRawOutput(string $raw, string $provider, string $model): array
    {
        // Limpiar fences markdown
        $raw = preg_replace('/```[a-z]*\n?/i', '', $raw);
        $raw = str_replace('```', '', $raw);
        $raw = trim($raw);

        // Mover preámbulo a notas si el LLM lo incluyó
        $preamble      = '';
        $configMarkers = [
            // Marcadores EXOS de módulo (respuesta ideal)
            '# Module devmgr',
            '# Module vlan',
            'configure snmp sysName',
            'configure vlan default',
            // Marcadores de sección usados por modelos modernos (qwen3, deepseek)
            'CONFIGURACIÓN FINAL:',
            'CONFIGURACION FINAL:',
            '🔧 CONFIGURACIÓN FINAL',
            '🔧 CONFIGURACION FINAL',
            'CONFIGURACIÓN BASE GENERADA',
            'CONFIGURACION BASE GENERADA',
            '✅ CONFIGURACIÓN',
            '✅ CONFIGURACION',
        ];

        foreach ($configMarkers as $marker) {
            $pattern = '/(#+\s*[^\n]*?)?' . preg_quote($marker, '/') . '/iu';
            if (preg_match($pattern, $raw, $m, PREG_OFFSET_CAPTURE)) {
                $offset = $m[0][1];
                if ($offset > 10) {
                    $preamble = trim(substr($raw, 0, $offset));
                    $raw      = trim(substr($raw, $offset));
                    break;
                }
            }
        }

        // Fallback: primera línea que sea comando EXOS real
        if ($preamble === '' && preg_match('/\n(configure |create vlan|enable ssh|disable telnet)/i', $raw, $m, PREG_OFFSET_CAPTURE)) {
            $offset = $m[0][1];
            if ($offset > 80) {
                $preamble = trim(substr($raw, 0, $offset));
                $raw      = trim(substr($raw, $offset + 1));
            }
        }

        // Separar notas de la configuración
        $notesMarker = '# === NOTAS DE CONVERSIÓN ===';
        $notesPos    = stripos($raw, $notesMarker);

        if ($notesPos === false) {
            foreach ([
                '## ⚠️ NOTAS', '## ⚠ NOTAS', '## NOTAS IMPORTANTES',
                '### NOTAS IMPORTANTES', '⚠️ NOTAS IMPORTANTES',
                '### Notas', '## Notas', '## NOTAS',
            ] as $alt) {
                $p = stripos($raw, $alt);
                if ($p !== false) { $notesPos = $p; $notesMarker = $alt; break; }
            }
        }

        if ($notesPos !== false) {
            $result = trim(substr($raw, 0, $notesPos));
            $notes  = trim(substr($raw, $notesPos + strlen($notesMarker)));
        } else {
            $result = $raw;
            $notes  = '';
        }

        // Combinar preámbulo + notas
        if ($preamble !== '') {
            $block = "=== ANÁLISIS DEL MODELO (generado automáticamente) ===\n\n{$preamble}";
            $notes = $notes !== '' ? "{$block}\n\n=== NOTAS DE CONVERSIÓN ===\n\n{$notes}" : $block;
        }

        return compact('result', 'notes', 'provider', 'model');
    }
}
