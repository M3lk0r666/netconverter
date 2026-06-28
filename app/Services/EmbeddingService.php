<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * EmbeddingService — Generación de vectores semánticos.
 *
 * ┌─────────────────────────────────────────────────────────────────────┐
 * │  ESTRATEGIA DE EMBEDDINGS                                           │
 * │                                                                     │
 * │  1. Modo ONLINE (Ollama disponible localmente):                     │
 * │     POST /api/embeddings {"model": "nomic-embed-text", "prompt": …} │
 * │     → Vector float[768]                                             │
 * │     Ideal para similitud semántica real (entiende contexto de red)  │
 * │                                                                     │
 * │  2. Modo OFFLINE (fallback sin Ollama):                             │
 * │     Feature-vector multi-hot sobre vocabulario de red fijo (20 dim) │
 * │     → Vector float[20]  (0.0 o 1.0 por feature)                    │
 * │     Basado en keywords del summary_text                             │
 * │     Funciona sin ninguna API — útil en entornos air-gapped          │
 * │                                                                     │
 * │  Selección automática:                                              │
 * │    isOllamaEmbeddingAvailable() → true  → Ollama                   │
 * │    isOllamaEmbeddingAvailable() → false → FeatureVector            │
 * └─────────────────────────────────────────────────────────────────────┘
 *
 * Configuración en .env:
 *   OLLAMA_BASE_URL=http://localhost:11434
 *   OLLAMA_EMBEDDING_MODEL=nomic-embed-text
 *   OLLAMA_EMBEDDING_MODEL=mxbai-embed-large   (alternativa, 1024 dim)
 */
class EmbeddingService
{
    /**
     * Vocabulario de features de red para el fallback feature-vector.
     * Cada posición en el vector corresponde a un feature slug.
     * Dimensión: N_FEATURES = 20
     */
    private const FEATURE_VOCABULARY = [
        'vlan',
        'trunk-access',
        'lacp',
        'mlag',
        'stp',
        'ospf',
        'bgp',
        'vrrp',
        'hsrp',
        'dhcp-relay',
        'acl',
        'vrf',
        'qos',
        'snmp',
        'ntp',
        'syslog',
        'management',
        'tacacs',
        'radius',
        'static-routing',
    ];

    /** Palabras clave para detectar features desde texto libre */
    private const KEYWORD_MAP = [
        'vlan'         => ['vlan', 'create vlan', 'vlan tag'],
        'trunk-access' => ['trunk', 'switchport', 'untagged', 'tagged', 'access port'],
        'lacp'         => ['lacp', 'channel-group', 'port-channel', 'sharing', 'lag'],
        'mlag'         => ['mlag', 'vpc', 'vss', 'stackwise', 'isl'],
        'stp'          => ['spanning-tree', 'stpd', 'rstp', 'mstp', 'pvst'],
        'ospf'         => ['ospf', 'router ospf', 'enable ospf'],
        'bgp'          => ['bgp', 'router bgp', 'neighbor remote-as'],
        'vrrp'         => ['vrrp', 'standby', 'vrrp vrid', 'hsrp'],
        'hsrp'         => ['standby', 'hsrp'],
        'dhcp-relay'   => ['helper-address', 'bootprelay', 'dhcp relay'],
        'acl'          => ['access-list', 'access-group', 'ip access', 'policy'],
        'vrf'          => ['vrf', 'ip vrf', 'vrf definition', 'vr-default'],
        'qos'          => ['qos', 'class-map', 'policy-map', 'service-policy', 'dscp', 'diffserv'],
        'snmp'         => ['snmp', 'snmp-server', 'snmpv3', 'community'],
        'ntp'          => ['ntp', 'sntp', 'ntp server', 'sntp-client'],
        'syslog'       => ['logging', 'syslog', 'log target'],
        'management'   => ['ssh', 'telnet', 'hostname', 'sys-name', 'username', 'account'],
        'tacacs'       => ['tacacs', 'aaa', 'tacacs-server'],
        'radius'       => ['radius', 'radius-server'],
        'static-routing' => ['ip route', 'iproute add', 'static route', 'default gateway'],
    ];

    // ─── API pública ──────────────────────────────────────────────────

    /**
     * Genera un embedding para el texto dado.
     * Selecciona automáticamente Ollama o fallback feature-vector.
     *
     * @param  string  $text   Texto a embedir (summary_text)
     * @return array{vector: float[], model: string, dim: int}
     */
    public function embed(string $text): array
    {
        if ($this->isOllamaEmbeddingAvailable()) {
            try {
                return $this->embedViaOllama($text);
            } catch (\Throwable $e) {
                Log::warning('EmbeddingService: Ollama falló, usando feature-vector', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $this->embedViaFeatureVector($text);
    }

    /**
     * Genera embeddings para múltiples textos en batch.
     *
     * @param  string[]  $texts
     * @return array[]   Array de {vector, model, dim}
     */
    public function embedBatch(array $texts): array
    {
        $results = [];
        foreach ($texts as $text) {
            $results[] = $this->embed($text);
        }
        return $results;
    }

    /**
     * ¿Está disponible Ollama para embeddings?
     * Comprueba el endpoint /api/tags (ligero, no genera embedding).
     */
    public function isOllamaEmbeddingAvailable(): bool
    {
        $baseUrl = rtrim(config('netconverter.ollama_base_url', 'http://localhost:11434'), '/');
        $model   = config('netconverter.ollama_embedding_model', self::FEATURE_VOCABULARY[0]);

        // Si no hay modelo de embedding configurado, usar feature-vector
        if (empty(config('netconverter.ollama_embedding_model'))) {
            return false;
        }

        try {
            $response = Http::timeout(3)->get("{$baseUrl}/api/tags");
            if (! $response->successful()) return false;

            // Verificar que el modelo de embedding esté disponible
            $models = collect($response->json('models') ?? [])
                ->pluck('name')
                ->toArray();

            $embModel = config('netconverter.ollama_embedding_model', 'nomic-embed-text');
            return collect($models)->contains(
                fn ($m) => str_starts_with($m, $embModel)
            );
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Nombre del modelo activo.
     */
    public function activeModel(): string
    {
        if ($this->isOllamaEmbeddingAvailable()) {
            return config('netconverter.ollama_embedding_model', 'nomic-embed-text');
        }
        return 'feature-vector-v1';
    }

    /**
     * Dimensión del vector del modelo activo.
     */
    public function activeDim(): int
    {
        return match ($this->activeModel()) {
            'nomic-embed-text'  => 768,
            'mxbai-embed-large' => 1024,
            default             => count(self::FEATURE_VOCABULARY),
        };
    }

    // ─── Modo ONLINE: Ollama ──────────────────────────────────────────

    /**
     * Genera embedding vía Ollama.
     * Usa /api/embeddings (endpoint dedicado para embeddings).
     */
    private function embedViaOllama(string $text): array
    {
        $baseUrl = rtrim(config('netconverter.ollama_base_url', 'http://localhost:11434'), '/');
        $model   = config('netconverter.ollama_embedding_model', 'nomic-embed-text');

        $response = Http::timeout(30)->post("{$baseUrl}/api/embeddings", [
            'model'  => $model,
            'prompt' => $text,
        ]);

        if ($response->failed()) {
            throw new \RuntimeException(
                "Ollama embedding falló: HTTP {$response->status()} — {$response->body()}"
            );
        }

        $embedding = $response->json('embedding');
        if (empty($embedding) || ! is_array($embedding)) {
            throw new \RuntimeException('Ollama devolvió embedding vacío o inválido');
        }

        return [
            'vector' => array_map('floatval', $embedding),
            'model'  => $model,
            'dim'    => count($embedding),
        ];
    }

    // ─── Modo OFFLINE: Feature-vector ────────────────────────────────

    /**
     * Genera un vector multi-hot basado en features de red detectadas en el texto.
     *
     * Algoritmo:
     *   1. Convertir texto a minúsculas.
     *   2. Para cada feature en el vocabulario, buscar sus keywords en el texto.
     *   3. Si alguna keyword está presente → 1.0 en esa posición; sino → 0.0.
     *   4. El vector resultante es de dimensión = N features del vocabulario.
     *
     * Fortalezas del fallback:
     *   - Cero dependencias externas.
     *   - Muy rápido (string matching simple).
     *   - Alta precisión para dominio de red (vocabulario controlado).
     *   - Cosine similarity funciona correctamente sobre él.
     *
     * Limitaciones:
     *   - Sin semántica contextual (OSPF ≠ OSPF área 0 vs área 1).
     *   - Sin pesos TF-IDF (presence/absence binaria).
     *   - No distingue entre configuración simple y compleja del mismo protocolo.
     */
    public function embedViaFeatureVector(string $text): array
    {
        $textLower = strtolower($text);
        $vector    = [];

        foreach (self::FEATURE_VOCABULARY as $feature) {
            $keywords = self::KEYWORD_MAP[$feature] ?? [$feature];
            $found    = false;

            foreach ($keywords as $keyword) {
                if (str_contains($textLower, strtolower($keyword))) {
                    $found = true;
                    break;
                }
            }

            $vector[] = $found ? 1.0 : 0.0;
        }

        // Normalizar a vector unitario para que cosine similarity sea equivalente a dot product
        $norm = sqrt(array_sum(array_map(fn ($v) => $v * $v, $vector)));
        if ($norm > 1e-10) {
            $vector = array_map(fn ($v) => $v / $norm, $vector);
        }

        return [
            'vector' => $vector,
            'model'  => 'feature-vector-v1',
            'dim'    => count($vector),
        ];
    }

    /**
     * Calcula similitud coseno entre dos vectores.
     * Función utilitaria estática para uso externo.
     *
     * @param  float[]  $a
     * @param  float[]  $b
     * @return float  [0.0, 1.0]
     */
    public static function cosine(array $a, array $b): float
    {
        if (count($a) !== count($b) || empty($a)) return 0.0;

        $dot  = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        foreach ($a as $i => $av) {
            $bv    = $b[$i] ?? 0.0;
            $dot  += $av * $bv;
            $normA += $av * $av;
            $normB += $bv * $bv;
        }

        $denom = sqrt($normA) * sqrt($normB);
        return $denom < 1e-10 ? 0.0 : (float) ($dot / $denom);
    }

    /**
     * Genera el summary_text canónico desde un array de metadatos.
     * Este texto es el input del embedding — debe ser consistente y descriptivo.
     *
     * @param array{
     *   source_vendor?: string,
     *   target_vendor?: string,
     *   role?: string,
     *   equipment_type?: string,
     *   features?: string[],
     *   vlan_count?: int,
     *   interface_count?: int,
     *   has_routing?: bool,
     *   hostname?: string,
     *   config_excerpt?: string
     * } $meta
     */
    public static function buildSummaryText(array $meta): string
    {
        $lines = [];

        if (! empty($meta['source_vendor'])) {
            $target = $meta['target_vendor'] ?? '?';
            $lines[] = "Conversión: {$meta['source_vendor']} → {$target}";
        }

        if (! empty($meta['role'])) {
            $lines[] = "Rol del equipo: {$meta['role']}";
        }

        if (! empty($meta['equipment_type'])) {
            $lines[] = "Tipo: {$meta['equipment_type']}";
        }

        if (! empty($meta['hostname'])) {
            $lines[] = "Hostname: {$meta['hostname']}";
        }

        if (! empty($meta['features'])) {
            $lines[] = "Features activas: " . implode(', ', (array) $meta['features']);
        }

        if (isset($meta['vlan_count']) && $meta['vlan_count'] > 0) {
            $lines[] = "VLANs: {$meta['vlan_count']}";
        }

        if (isset($meta['interface_count']) && $meta['interface_count'] > 0) {
            $lines[] = "Interfaces: {$meta['interface_count']}";
        }

        if (! empty($meta['config_excerpt'])) {
            $lines[] = "Extracto de config: " . mb_substr($meta['config_excerpt'], 0, 300);
        }

        return implode("\n", array_filter($lines));
    }
}
