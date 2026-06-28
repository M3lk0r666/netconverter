<?php

declare(strict_types=1);

namespace App\Services\ConfigBuilder;

/**
 * Construye el prompt para el LLM a partir del form_data del wizard.
 *
 * Cada método privado corresponde a un módulo EXOS (# Module xxx configuration.)
 * para facilitar la extensión futura: agregar un nuevo módulo = agregar un método.
 *
 * Módulos base cubiertos (identificados en configuración de referencia):
 *   devmgr     → hostname, location, contact
 *   vlan       → create + tag + asignación de puertos + IP + ipforwarding
 *   rtmgr      → default route
 *   aaa        → usuarios locales
 *   ems        → syslog
 *   exsshd     → ssh2
 *   netTools   → sntp/ntp
 *   poe        → deshabilitar inline-power
 *   snmpMaster → SNMPv3
 *   stp        → stpd
 *   telnetd    → disable telnet
 *   thttpd     → disable web http
 */
class ConfigBuilderPromptService
{
    /**
     * Genera el prompt completo para el LLM.
     */
    public function buildPrompt(array $formData): string
    {
        $sections = [
            $this->systemPromptIntro(),
            $this->buildDataSection($formData),
            $this->buildInstructions(),
        ];

        return implode("\n\n", array_filter($sections));
    }

    // ─── Intro del system prompt ──────────────────────────────────

    private function systemPromptIntro(): string
    {
        return <<<'INTRO'
Eres un experto en Extreme Networks EXOS. Tu tarea es generar una configuración EXOS completa, válida y lista para implementar en un switch Extreme, basándote EXCLUSIVAMENTE en la información estructurada que te proporciono.

REGLAS ABSOLUTAS:
1. Tu respuesta debe comenzar DIRECTAMENTE con el primer comando o comentario (#).
   PROHIBIDO escribir texto introductorio, análisis previo, tablas markdown o encabezados antes de la configuración.
2. NUNCA inventes comandos, IPs, VLANs o parámetros que no estén en los datos recibidos.
3. Usa SIEMPRE la sintaxis EXOS correcta:
   - VLANs con nombre entre comillas: create vlan "NOMBRE" tag ID
   - Asignación de puertos: configure vlan "NOMBRE" add ports X untagged|tagged
   - IP en VLAN: configure vlan "NOMBRE" ipaddress X.X.X.X MASCARA
   - Default route: configure iproute add default X.X.X.X
   - SSH2: enable ssh2
   - Telnet: disable telnet
   - Web HTTP: disable web http
4. Incluye comentarios de sección con el formato: # Module xxx configuration.
5. Al final incluye la sección: # === NOTAS DE CONVERSIÓN === con observaciones relevantes.
INTRO;
    }

    // ─── Datos del formulario ────────────────────────────────────

    private function buildDataSection(array $fd): string
    {
        $parts = ["=== DATOS PARA GENERAR LA CONFIGURACIÓN ===\n"];

        $parts[] = $this->sectionSystem($fd['system'] ?? []);
        $parts[] = $this->sectionVlans($fd['vlans'] ?? []);
        $parts[] = $this->sectionPortAssignments($fd['vlans'] ?? [], $fd['port_assignments'] ?? []);
        $parts[] = $this->sectionPorts($fd['ports'] ?? []);
        $parts[] = $this->sectionRouting($fd['routing'] ?? []);
        $parts[] = $this->sectionUsers($fd['users'] ?? []);
        $parts[] = $this->sectionSecurity($fd['security'] ?? []);
        $parts[] = $this->sectionServices($fd['services'] ?? []);
        $parts[] = $this->sectionStp($fd['stp'] ?? []);
        $parts[] = $this->sectionSnmp($fd['snmp'] ?? []);

        if (!empty($fd['extra_config'])) {
            $parts[] = $this->sectionExtra($fd['extra_config']);
        }

        return implode("\n", array_filter($parts));
    }

    // ── Módulo: devmgr ───────────────────────────────────────────

    private function sectionSystem(array $s): string
    {
        if (empty($s)) return '';

        $lines   = ["[SISTEMA]"];
        $sysname = $s['sysname']   ?? '';
        $sysloc  = $s['syslocation'] ?? '';
        $serial  = $s['serial']    ?? '';
        $ports   = $s['port_count'] ?? '';
        $mode    = $s['mode']      ?? 'standalone';
        $stacks  = $s['stack_count'] ?? 1;

        if ($sysname) $lines[] = "  Hostname (SysName): {$sysname}";
        if ($sysloc)  $lines[] = "  Ubicación (SysLocation): {$sysloc}";
        if ($serial)  $lines[] = "  Número de serie: {$serial}";
        if ($ports)   $lines[] = "  Total de puertos: {$ports}";
        $lines[] = "  Modo: " . ($mode === 'stack' ? "Stack de {$stacks} unidades" : 'Standalone');

        return implode("\n", $lines);
    }

    // ── Módulo: vlan ─────────────────────────────────────────────

    private function sectionVlans(array $vlans): string
    {
        if (empty($vlans)) return '';

        $lines = ["[VLANs]"];
        foreach ($vlans as $i => $v) {
            $tag  = $v['tag']  ?? '—';
            $name = $v['name'] ?? "VLAN{$tag}";
            $ip   = !empty($v['ip']) ? "  IP: {$v['ip']} {$v['mask']}" : '';
            $fwd  = !empty($v['ipforwarding']) ? '  ipforwarding: SI' : '';
            $lines[] = "  #{$tag} nombre=\"{$name}\"{$ip}{$fwd}";
        }
        return implode("\n", $lines);
    }

    // ── Módulo: asignación de puertos ────────────────────────────

    private function sectionPortAssignments(array $vlans, array $assigns): string
    {
        if (empty($assigns)) return '';

        $lines = ["[ASIGNACIÓN DE PUERTOS POR VLAN]"];
        $lines[] = "  Formato: VLAN_nombre → puertos (tagged|untagged)";
        foreach ($assigns as $a) {
            $vlan  = $a['vlan']  ?? '—';
            $ports = $a['ports'] ?? '—';
            $mode  = $a['mode']  ?? 'untagged';
            $lines[] = "  {$vlan} → {$ports} ({$mode})";
        }
        return implode("\n", $lines);
    }

    // ── Módulo: puertos individuales ─────────────────────────────

    private function sectionPorts(array $ports): string
    {
        $lines = [];

        if (!empty($ports['disabled'])) {
            $lines[] = "[PUERTOS]";
            $lines[] = "  Deshabilitar puertos: {$ports['disabled']}";
        }
        if (!empty($ports['poe_disabled'])) {
            if (empty($lines)) $lines[] = "[PUERTOS]";
            $lines[] = "  Deshabilitar PoE (inline-power) en puertos: {$ports['poe_disabled']}";
        }
        if (!empty($ports['descriptions'])) {
            if (empty($lines)) $lines[] = "[PUERTOS]";
            $lines[] = "  Descripciones de puertos:";
            foreach ($ports['descriptions'] as $d) {
                if (!empty($d['port']) && !empty($d['description'])) {
                    $lines[] = "    Puerto {$d['port']}: {$d['description']}";
                }
            }
        }

        return empty($lines) ? '' : implode("\n", $lines);
    }

    // ── Módulo: rtmgr ────────────────────────────────────────────

    private function sectionRouting(array $routing): string
    {
        if (empty($routing['default_gateway'])) return '';

        return "[RUTAS]\n  Default gateway: {$routing['default_gateway']}";
    }

    // ── Módulo: aaa ──────────────────────────────────────────────

    private function sectionUsers(array $users): string
    {
        if (empty($users)) return '';

        $lines = ["[USUARIOS LOCALES]"];
        foreach ($users as $u) {
            if (empty($u['username'])) continue;
            $role = $u['role'] ?? 'user';
            $pass = !empty($u['password']) ? '(con contraseña)' : '(sin contraseña)';
            $lines[] = "  Usuario: {$u['username']}  Tipo: {$role}  {$pass}";

            // Guardar la contraseña en claro para que el LLM la use
            // El LLM la incluirá como: configure account USERNAME PASSWORD
            if (!empty($u['password'])) {
                $lines[] = "    Contraseña: {$u['password']}";
            }
        }
        return implode("\n", $lines);
    }

    // ── Módulo: exsshd + telnetd + thttpd ───────────────────────

    private function sectionSecurity(array $sec): string
    {
        $lines   = ["[SEGURIDAD]"];
        $hasData = false;

        $ssh2   = $sec['ssh2']    ?? true;
        $telnet = $sec['telnet']  ?? false;
        $web    = $sec['web_http'] ?? false;

        $lines[] = "  SSH2: " . ($ssh2   ? 'HABILITAR (enable ssh2)'    : 'no configurar');
        $lines[] = "  Telnet: " . ($telnet ? 'habilitar'               : 'DESHABILITAR (disable telnet)');
        $lines[] = "  Web HTTP: " . ($web  ? 'habilitar'               : 'DESHABILITAR (disable web http)');
        $hasData = true;

        return $hasData ? implode("\n", $lines) : '';
    }

    // ── Módulo: ems (syslog) + netTools (sntp) ──────────────────

    private function sectionServices(array $svc): string
    {
        $lines = [];

        if (!empty($svc['syslog_server'])) {
            $lines[] = "[SYSLOG]";
            $lines[] = "  Servidor: {$svc['syslog_server']}";
            $lines[] = "  VR: VR-Default  Facility: local0";
        }

        if (!empty($svc['ntp_primary'])) {
            $lines[] = "[NTP/SNTP]";
            $lines[] = "  Servidor primario: {$svc['ntp_primary']}";
            if (!empty($svc['ntp_secondary'])) {
                $lines[] = "  Servidor secundario: {$svc['ntp_secondary']}";
            }
        }

        return empty($lines) ? '' : implode("\n", $lines);
    }

    // ── Módulo: stp ──────────────────────────────────────────────

    private function sectionStp(array $stp): string
    {
        if (empty($stp) || !isset($stp['enabled'])) return '';

        $enabled = (bool) $stp['enabled'];
        $mode    = $stp['mode'] ?? 'dot1d';
        $lines   = ["[STP]"];
        $lines[] = "  Estado: " . ($enabled ? 'HABILITAR' : 'DESHABILITAR');
        $lines[] = "  Modo: {$mode}";

        return implode("\n", $lines);
    }

    // ── Módulo: snmpMaster ───────────────────────────────────────

    private function sectionSnmp(array $snmp): string
    {
        if (empty($snmp['enabled'])) return '';

        $lines = ["[SNMP v3]"];
        if (!empty($snmp['username']))     $lines[] = "  Usuario: {$snmp['username']}";
        if (!empty($snmp['group']))        $lines[] = "  Grupo: {$snmp['group']}";
        if (!empty($snmp['auth_password'])) $lines[] = "  Auth (SHA): (contraseña configurada)";
        if (!empty($snmp['priv_password'])) $lines[] = "  Priv (AES-128): (contraseña configurada)";
        if (!empty($snmp['trap_host']))    $lines[] = "  Trap host: {$snmp['trap_host']}";

        $lines[] = "  Deshabilitar SNMPv1/v2c: SI";
        $lines[] = "  Habilitar SNMPv3: SI";

        return implode("\n", $lines);
    }

    // ── Configuración adicional manual ───────────────────────────

    private function sectionExtra(string $extra): string
    {
        return "[CONFIGURACIÓN ADICIONAL DEL INGENIERO]\n"
            . "  Integrar exactamente los siguientes bloques EXOS respetando la estructura:\n"
            . $extra;
    }

    // ─── Instrucciones finales ───────────────────────────────────

    private function buildInstructions(): string
    {
        return <<<'INST'
=== INSTRUCCIONES DE GENERACIÓN ===

Genera la configuración EXOS completa siguiendo este orden de módulos:
1.  # Module devmgr configuration.    → configure snmp sysName / sysLocation
2.  # Module vlan configuration.      → delete default + create vlans + asignar puertos + IPs + ipforwarding
3.  # Module rtmgr configuration.     → configure iproute add default
4.  # Module aaa configuration.       → configure account USERNAME PASSWORD
5.  # Module ems configuration.       → configure syslog (si aplica)
6.  # Module exsshd configuration.    → enable ssh2
7.  # Module netTools configuration.  → configure sntp-client (si aplica)
8.  # Module poe configuration.       → disable inline-power ports X (si aplica)
9.  # Module snmpMaster configuration. → SNMPv3 (si aplica)
10. # Module stp configuration.       → enable/disable stpd s0 (si aplica)
11. # Module telnetd configuration.   → disable telnet
12. # Module thttpd configuration.    → disable web http
13. Configuración adicional del ingeniero (si existe)

Al final añade:
# === NOTAS DE CONVERSIÓN ===
- Resumen de lo generado
- Advertencias o consideraciones importantes
- Campos que requieren ajuste manual (contraseñas SNMP, certificados, etc.)
INST;
    }
}
