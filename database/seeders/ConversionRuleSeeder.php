<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ConversionRule;
use App\Models\Feature;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

/**
 * Reglas de conversión entre fabricantes.
 *
 * Cada regla describe la INTENCIÓN FUNCIONAL (qué hace la config en origen)
 * y la PLANTILLA DE DESTINO (cómo expresar esa funcionalidad en el destino).
 *
 * Pares cubiertos:
 *   - cisco-ios   → extreme-exos
 *   - cisco-ios   → aruba-oscx
 *   - extreme-exos → cisco-ios
 */
class ConversionRuleSeeder extends Seeder
{
    public function run(): void
    {
        $vendors  = Vendor::pluck('id', 'slug')->toArray();
        $features = Feature::pluck('id', 'slug')->toArray();

        // ─────────────────────────────────────────────────────────────────
        // CISCO IOS → EXTREME EXOS
        // ─────────────────────────────────────────────────────────────────

        $ciosId  = $vendors['cisco-ios']     ?? null;
        $exosId  = $vendors['extreme-exos']  ?? null;
        $arubaId = $vendors['aruba-oscx']    ?? null;

        if ($ciosId && $exosId) {
            $this->seedCiscoToExos($ciosId, $exosId, $features);
        }

        if ($ciosId && $arubaId) {
            $this->seedCiscoToAruba($ciosId, $arubaId, $features);
        }

        if ($exosId && $ciosId) {
            $this->seedExosToCisco($exosId, $ciosId, $features);
        }
    }

    // ═══════════════════════════════════════════════════════════════════
    // CISCO IOS → EXTREME EXOS
    // ═══════════════════════════════════════════════════════════════════

    private function seedCiscoToExos(int $srcId, int $dstId, array $features): void
    {
        $rules = [

            // ── Sistema ──────────────────────────────────────────────

            [
                'feature_id'         => $features['management'] ?? null,
                'rule_name'          => 'hostname → sys-name',
                'priority'           => 10,
                'condition_notes'    => 'Siempre aplica — el hostname es obligatorio en EXOS',
                'source_description' => 'hostname SW-NOMBRE — nombre del dispositivo en IOS',
                'target_template'    => "configure sys-name {hostname}",
                'target_notes'       => 'EXOS no tiene límite de longitud pero se recomienda máximo 32 caracteres. Evitar espacios.',
            ],
            [
                'feature_id'         => $features['management'] ?? null,
                'rule_name'          => 'management IP → management VLAN IP',
                'priority'           => 20,
                'condition_notes'    => 'Aplica cuando hay una interfaz VLAN de gestión (típicamente VLAN 1 o MGMT)',
                'source_description' => 'interface Vlan{id} / ip address {ip} {mask} — SVI de gestión en IOS',
                'target_template'    => "configure vlan {vlan_name} ipaddress {ip}/{prefix}\nconfigure iproute add default {gateway}",
                'target_notes'       => 'EXOS utiliza notación CIDR. La VLAN debe existir previamente con create vlan. En stacks la interfaz de gestión puede ser mgmt.',
            ],

            // ── VLANs ────────────────────────────────────────────────

            [
                'feature_id'         => $features['vlan'] ?? null,
                'rule_name'          => 'VLAN database → create vlan',
                'priority'           => 10,
                'condition_notes'    => 'Aplica para cada VLAN definida en el bloque vlan database o vlan {id}',
                'source_description' => "vlan {id}\n name {name} — definición de VLAN con nombre en IOS",
                'target_template'    => "create vlan {name} tag {id}",
                'target_notes'       => 'Los nombres de VLAN en EXOS son ÚNICOS globalmente — no puede haber duplicados aunque las VLAN IDs sean distintas. Si el nombre tiene espacios, usar guión bajo. La VLAN 1 (Default) ya existe y no se puede crear.',
            ],
            [
                'feature_id'         => $features['vlan'] ?? null,
                'rule_name'          => 'SVI VLAN → VLAN IP address',
                'priority'           => 20,
                'condition_notes'    => 'Aplica para interfaces Vlan{id} con ip address configurada',
                'source_description' => "interface Vlan{id}\n ip address {ip} {mask}\n no shutdown — SVI de enrutamiento en IOS",
                'target_template'    => "configure vlan {vlan_name} ipaddress {ip}/{prefix}",
                'target_notes'       => 'EXOS habilita el enrutamiento de la VLAN automáticamente al asignar IP. No se requiere "no shutdown". Usar el nombre de la VLAN, no el ID.',
            ],

            // ── Puertos de Acceso ─────────────────────────────────────

            [
                'feature_id'         => $features['trunk-access'] ?? $features['vlan'] ?? null,
                'rule_name'          => 'switchport access → vlan add ports untagged',
                'priority'           => 10,
                'condition_notes'    => 'Aplica para interfaces con switchport mode access + switchport access vlan',
                'source_description' => "interface {iface}\n switchport mode access\n switchport access vlan {id} — puerto de acceso IOS",
                'target_template'    => "configure vlan {vlan_name} add ports {port} untagged",
                'target_notes'       => "Primero quitar el puerto de la VLAN Default si aplica:\n  configure vlan Default delete ports {port}\nEn EXOS un puerto solo puede pertenecer a UNA VLAN como untagged.",
            ],

            // ── Puertos Trunk ─────────────────────────────────────────

            [
                'feature_id'         => $features['trunk-access'] ?? $features['vlan'] ?? null,
                'rule_name'          => 'switchport trunk → vlan add ports tagged',
                'priority'           => 10,
                'condition_notes'    => 'Aplica para interfaces con switchport mode trunk y lista de VLANs permitidas',
                'source_description' => "interface {iface}\n switchport mode trunk\n switchport trunk allowed vlan {vlan_list} — trunk IOS",
                'target_template'    => "# Para cada VLAN en la lista:\nconfigure vlan {vlan_name} add ports {port} tagged",
                'target_notes'       => "En EXOS no existe el concepto de 'native VLAN en trunk'. La VLAN nativa de IOS debe configurarse como untagged:\n  configure vlan {native_vlan_name} add ports {port} untagged\nSi trunk allowed vlan all, se deben agregar TODAS las VLANs manualmente.",
            ],

            // ── LACP / LAG ────────────────────────────────────────────

            [
                'feature_id'         => $features['lacp'] ?? null,
                'rule_name'          => 'channel-group → sharing',
                'priority'           => 10,
                'condition_notes'    => 'Aplica para interfaces con channel-group {id} mode active/passive',
                'source_description' => "interface {iface}\n channel-group {id} mode active — miembro de LAG LACP en IOS",
                'target_template'    => "enable sharing {master_port} grouping {port1},{port2},... algorithm address-based L3_L4 lacp",
                'target_notes'       => "En EXOS el puerto 'master' del grupo es el que tiene el índice más bajo en la lista. El algoritmo L3_L4 es el equivalente al load-balance src-dst-ip de IOS. Verificar que todos los puertos miembros estén en la misma VLAN antes del agrupamiento.\nLa numeración del LAG en IOS (Po1) NO se traduce directamente — usar el puerto físico maestro.",
            ],

            // ── STP ───────────────────────────────────────────────────

            [
                'feature_id'         => $features['stp'] ?? null,
                'rule_name'          => 'spanning-tree mode rapid-pvst → STPD RSTP',
                'priority'           => 10,
                'condition_notes'    => 'Aplica cuando el origen usa Rapid-PVST+ (modo por defecto en IOS)',
                'source_description' => "spanning-tree mode rapid-pvst\nspanning-tree vlan {id} priority {priority} — Rapid-PVST+ en IOS",
                'target_template'    => "# Configuración RSTP global:\nconfigure stpd s0 mode dot1w\nconfigure stpd s0 add vlan {vlan_name} ports all\nenable stpd s0\n\n# Priority equivalente (IOS 4096 bloques → EXOS 0-61440):\nconfigure stpd s0 priority {priority}",
                'target_notes'       => 'EXOS no tiene PVST+ (una instancia STP por VLAN). La instancia s0 es la única por defecto. Para múltiples instancias por VLAN, usar MSTP.\nIOS priority 32768 = EXOS priority 32768.',
            ],
            [
                'feature_id'         => $features['stp'] ?? null,
                'rule_name'          => 'spanning-tree mode mst → configure stpd MSTP',
                'priority'           => 10,
                'condition_notes'    => 'Aplica cuando el origen usa MST (Multiple Spanning Tree)',
                'source_description' => "spanning-tree mode mst\nspanning-tree mst configuration\n instance {id} vlan {vlan_list}\n name {region}\n revision {rev} — MSTP en IOS",
                'target_template'    => "# Crear instancias STPD para MSTP:\ncreate stpd {stpd_name}\nconfigure stpd {stpd_name} mode mstp cist\nconfigure stpd {stpd_name} add vlan {vlan_name} ports all\nenable stpd {stpd_name}\n\n# Region MST:\nconfigure mstp region {region_name}\nconfigure mstp revision {revision}",
                'target_notes'       => 'EXOS soporta MSTP nativo. La instancia CIST (Common Internal Spanning Tree) equivale a la instancia 0 de IOS MST. Cada instancia MST requiere su propio stpd en EXOS.',
            ],
            [
                'feature_id'         => $features['stp'] ?? null,
                'rule_name'          => 'spanning-tree portfast → portfast',
                'priority'           => 20,
                'condition_notes'    => 'Aplica en puertos de acceso con spanning-tree portfast',
                'source_description' => "interface {iface}\n spanning-tree portfast — borde STP en IOS",
                'target_template'    => "configure stpd s0 ports edge-safeguard {port}",
                'target_notes'       => 'edge-safeguard es el equivalente EXOS a portfast + bpduguard combinados.',
            ],

            // ── VRRP / HSRP ──────────────────────────────────────────

            [
                'feature_id'         => $features['vrrp'] ?? null,
                'rule_name'          => 'HSRP → VRRP',
                'priority'           => 10,
                'condition_notes'    => 'Aplica cuando el origen usa HSRP (standby). EXOS solo soporta VRRP estándar.',
                'source_description' => "interface Vlan{id}\n standby {group} ip {vip}\n standby {group} priority {prio}\n standby {group} preempt — HSRP en IOS",
                'target_template'    => "# VRRP en EXOS se configura por VLAN:\ncreate vrrp {vlan_name} vrid {vrid}\nconfigure vrrp {vlan_name} vrid {vrid} add {vip}\nconfigure vrrp {vlan_name} vrid {vrid} priority {priority}\nconfigure vrrp {vlan_name} vrid {vrid} preempt\nenable vrrp {vlan_name} vrid {vrid}",
                'target_notes'       => "HSRP group ≠ VRRP VRID en protocolo, pero se puede usar el mismo número.\nHSRP usa la IP virtual como MAC 0000.0c07.ac{group_hex} — VRRP usa 0000.5e00.01{vrid_hex}.\nSi el tráfico downstream depende de la MAC HSRP, se deberán actualizar las tablas ARP/MAC de dispositivos dependientes.",
            ],
            [
                'feature_id'         => $features['vrrp'] ?? null,
                'rule_name'          => 'VRRP IOS → VRRP EXOS',
                'priority'           => 5,
                'condition_notes'    => 'Aplica cuando el origen ya usa VRRP estándar (vrrp {group} ip)',
                'source_description' => "interface Vlan{id}\n vrrp {group} ip {vip}\n vrrp {group} priority {prio} — VRRP nativo en IOS",
                'target_template'    => "create vrrp {vlan_name} vrid {group}\nconfigure vrrp {vlan_name} vrid {group} add {vip}\nconfigure vrrp {vlan_name} vrid {group} priority {priority}\nenable vrrp {vlan_name} vrid {group}",
                'target_notes'       => 'La conversión es directa cuando el origen ya usa VRRP. Verificar que el VRID sea único por VLAN.',
            ],

            // ── OSPF ─────────────────────────────────────────────────

            [
                'feature_id'         => $features['ospf'] ?? null,
                'rule_name'          => 'router ospf → enable ospf',
                'priority'           => 10,
                'condition_notes'    => 'Aplica para bloques router ospf {process_id}',
                'source_description' => "router ospf {pid}\n router-id {rid}\n network {net} {wildcard} area {area} — OSPF básico en IOS",
                'target_template'    => "# Habilitar OSPF global:\nenable ospf\nconfigure ospf routerid {router_id}\n\n# Habilitar OSPF por VLAN (equivalente a network statement):\nconfigure ospf add vlan {vlan_name} area {area}",
                'target_notes'       => "EXOS no tiene el concepto de process-ID OSPF.\nEl network statement se reemplaza por la habilitación de OSPF en cada VLAN individualmente.\nLa wildcard de IOS se invierte para obtener la máscara: 0.0.255.255 → /16.\nOSPF en EXOS requiere que el enrutamiento IP esté habilitado: enable iprouting",
            ],

            // ── BGP ───────────────────────────────────────────────────

            [
                'feature_id'         => $features['bgp'] ?? null,
                'rule_name'          => 'router bgp → configure bgp',
                'priority'           => 10,
                'condition_notes'    => 'Aplica para bloques router bgp {asn}. Requiere licencia BGP en EXOS.',
                'source_description' => "router bgp {asn}\n bgp router-id {rid}\n neighbor {ip} remote-as {peer_as}\n neighbor {ip} description {desc} — BGP básico IOS",
                'target_template'    => "# EXOS BGP requiere licencia:\nenable bgp\nconfigure bgp AS-number {asn}\nconfigure bgp routerid {router_id}\n\n# Vecino BGP:\ncreate bgp neighbor {peer_ip} remote-AS-number {peer_as}\nconfigure bgp neighbor {peer_ip} description {description}\nenable bgp neighbor {peer_ip}",
                'target_notes'       => '⚠️ BGP en EXOS requiere licencia Advanced Edge o superior. Verificar disponibilidad antes de la migración. La sintaxis es diferente a IOS — todos los comandos empiezan con configure/create bgp.',
            ],

            // ── Rutas Estáticas ───────────────────────────────────────

            [
                'feature_id'         => $features['static-routing'] ?? $features['routing'] ?? null,
                'rule_name'          => 'ip route → iproute add',
                'priority'           => 10,
                'condition_notes'    => 'Aplica para rutas estáticas incluyendo la ruta por defecto',
                'source_description' => "ip route {network} {mask} {nexthop} — ruta estática IOS\nip route 0.0.0.0 0.0.0.0 {gw} — ruta por defecto",
                'target_template'    => "# Ruta estática:\nconfigure iproute add {network}/{prefix} {nexthop}\n\n# Ruta por defecto:\nconfigure iproute add default {gateway}",
                'target_notes'       => 'EXOS usa notación CIDR. La máscara /0 equivale a la ruta por defecto (add default). Verificar que iprouting esté habilitado: enable iprouting',
            ],

            // ── DHCP Relay ────────────────────────────────────────────

            [
                'feature_id'         => $features['dhcp-relay'] ?? null,
                'rule_name'          => 'ip helper-address → dhcp-relay',
                'priority'           => 10,
                'condition_notes'    => 'Aplica para interfaces SVI con ip helper-address configurado',
                'source_description' => "interface Vlan{id}\n ip helper-address {server_ip} — DHCP relay en IOS",
                'target_template'    => "configure bootprelay add {server_ip}\nconfigure bootprelay vlan {vlan_name}",
                'target_notes'       => 'En EXOS se llama bootprelay (protocolo BOOTP/DHCP). Se configura globalmente y luego se asocia a la VLAN. Requiere enable bootprelay si no está activo.',
            ],

            // ── NTP ───────────────────────────────────────────────────

            [
                'feature_id'         => $features['ntp'] ?? null,
                'rule_name'          => 'ntp server → sntp-client',
                'priority'           => 10,
                'condition_notes'    => 'Aplica para ntp server {ip} en IOS',
                'source_description' => "ntp server {ip}\nntp source {interface} — NTP client en IOS",
                'target_template'    => "enable sntp-client\nconfigure sntp-client primary {server_ip}\nenable sntp-client update-now",
                'target_notes'       => "EXOS usa SNTP (Simple NTP), no NTP completo en versiones legacy.\nEn EXOS 30.x+ se puede usar configure sntp-client primary/secondary.\nNo hay soporte de NTP stratum configuration equivalente a IOS.",
            ],

            // ── Syslog ────────────────────────────────────────────────

            [
                'feature_id'         => $features['syslog'] ?? null,
                'rule_name'          => 'logging host → syslog server',
                'priority'           => 10,
                'condition_notes'    => 'Aplica para logging host {ip} en IOS',
                'source_description' => "logging host {ip}\nlogging facility {facility}\nlogging trap {level} — Syslog en IOS",
                'target_template'    => "configure syslog add {server_ip}:{port} {vr} {facility}\nenable log target syslog {server_ip}:{port} {vr}\nconfigure log target syslog {server_ip}:{port} {vr} severity {level} match any",
                'target_notes'       => "Puerto por defecto UDP 514. Virtual Router (VR) normalmente es VR-Default o VR-Mgmt.\nEn EXOS el facility debe ser uno de: local0-local7, kern, user, mail, etc.\nEl severity en EXOS: critical, error, warning, notice, info, debug.",
            ],

            // ── SNMP ──────────────────────────────────────────────────

            [
                'feature_id'         => $features['snmp'] ?? null,
                'rule_name'          => 'snmp-server community → configure snmp',
                'priority'           => 10,
                'condition_notes'    => 'Aplica para snmp-server community en IOS',
                'source_description' => "snmp-server community {string} RO\nsnmp-server community {string} RW\nsnmp-server location {loc}\nsnmp-server contact {contact} — SNMPv2c en IOS",
                'target_template'    => "configure snmp add community readonly {string}\nconfigure snmp add community readwrite {string}\nconfigure snmp sysContact \"{contact}\"\nconfigure snmp sysLocation \"{location}\"",
                'target_notes'       => "La comunidad de solo lectura es 'readonly' en EXOS (no 'RO').\nSi se migra a SNMPv3: configure snmpv3 add user {user} authentication md5 {pass} privacy des {pass}",
            ],

            // ── AAA / TACACS+ / RADIUS ────────────────────────────────

            [
                'feature_id'         => $features['tacacs'] ?? $features['radius'] ?? null,
                'rule_name'          => 'aaa new-model TACACS → configure radius/tacacs',
                'priority'           => 10,
                'condition_notes'    => 'Aplica cuando hay aaa new-model con tacacs-server o radius-server',
                'source_description' => "aaa new-model\ntacacs-server host {ip} key {secret}\naaa authentication login default group tacacs+ local — TACACS+/AAA en IOS",
                'target_template'    => "# TACACS+ en EXOS:\nconfigure tacacs primary server {ip} {port} client-ip {mgmt_ip} vr VR-Mgmt\nconfigure tacacs primary shared-secret {secret}\nenable tacacs\n\n# RADIUS en EXOS (si aplica):\nconfigure radius primary server {ip} {port} client-ip {mgmt_ip} vr VR-Mgmt\nconfigure radius primary shared-secret {secret}\nenable radius",
                'target_notes'       => "EXOS soporta TACACS+ y RADIUS para autenticación CLI.\nEl client-ip debe ser la IP de gestión del switch EXOS.\nPara fallback local: configure tacacs-accounting [no equivale exactamente al fallback IOS].",
            ],

            // ── SSH ───────────────────────────────────────────────────

            [
                'feature_id'         => $features['management'] ?? null,
                'rule_name'          => 'ip ssh → enable ssh2',
                'priority'           => 30,
                'condition_notes'    => 'Aplica cuando hay ip ssh version 2 o ip ssh en IOS',
                'source_description' => "ip ssh version 2\nip ssh time-out {sec}\nip ssh authentication-retries {n} — SSH en IOS",
                'target_template'    => "enable ssh2\nconfigure ssh2 key-exchange-method dh-group14-sha256\nconfigure ssh2 idle-time {minutes}",
                'target_notes'       => "En EXOS 22.x+ SSH2 está disponible por defecto.\nPara generar claves: configure ssh2 key generate modulus 2048\nNo requiere 'crypto key generate rsa' equivalente — EXOS genera las claves automáticamente.",
            ],

            // ── Usuarios Locales ──────────────────────────────────────

            [
                'feature_id'         => $features['management'] ?? null,
                'rule_name'          => 'username → create account',
                'priority'           => 30,
                'condition_notes'    => 'Aplica para usuarios locales con username {user} privilege {level}',
                'source_description' => "username {user} privilege {level} secret {password} — usuario local IOS",
                'target_template'    => "create account admin {username}\n# Contraseña se ingresa de forma interactiva o:\nconfigure account {username} password {password}",
                'target_notes'       => "En EXOS hay dos tipos de cuenta: admin (acceso total) y user (solo lectura).\nPrivilege 15 en IOS → admin en EXOS.\nPrivilege 1-14 en IOS → user en EXOS.\nLas contraseñas no se almacenan en texto plano en EXOS.",
            ],

        ];

        foreach ($rules as $rule) {
            ConversionRule::firstOrCreate(
                [
                    'source_vendor_id' => $srcId,
                    'target_vendor_id' => $dstId,
                    'rule_name'        => $rule['rule_name'],
                ],
                array_merge($rule, [
                    'source_vendor_id' => $srcId,
                    'target_vendor_id' => $dstId,
                    'active'           => true,
                ])
            );
        }
    }

    // ═══════════════════════════════════════════════════════════════════
    // CISCO IOS → ARUBA OS-CX
    // ═══════════════════════════════════════════════════════════════════

    private function seedCiscoToAruba(int $srcId, int $dstId, array $features): void
    {
        $rules = [

            [
                'feature_id'         => $features['management'] ?? null,
                'rule_name'          => 'hostname → hostname (Aruba)',
                'priority'           => 10,
                'source_description' => "hostname {name} — nombre del dispositivo en IOS",
                'target_template'    => "hostname {name}",
                'target_notes'       => 'Aruba OS-CX usa la misma sintaxis que IOS para hostname. No hay diferencia funcional.',
            ],
            [
                'feature_id'         => $features['vlan'] ?? null,
                'rule_name'          => 'vlan {id} name → vlan {id} / name (Aruba)',
                'priority'           => 10,
                'condition_notes'    => 'Aplica para cada VLAN definida en IOS',
                'source_description' => "vlan {id}\n name {name} — definición de VLAN en IOS",
                'target_template'    => "vlan {id}\n    name {name}\n    no shutdown",
                'target_notes'       => 'La sintaxis Aruba OS-CX es muy similar a IOS. No hay restricción de unicidad de nombre como en EXOS.',
            ],
            [
                'feature_id'         => $features['trunk-access'] ?? $features['vlan'] ?? null,
                'rule_name'          => 'switchport access → access vlan (Aruba)',
                'priority'           => 10,
                'source_description' => "interface {iface}\n switchport mode access\n switchport access vlan {id} — access port IOS",
                'target_template'    => "interface {iface}\n    no routing\n    vlan access {id}",
                'target_notes'       => 'En Aruba OS-CX el comando "no routing" deshabilita el enrutamiento L3 en la interfaz, equivalente a "switchport" en IOS. La VLAN debe existir previamente.',
            ],
            [
                'feature_id'         => $features['trunk-access'] ?? $features['vlan'] ?? null,
                'rule_name'          => 'switchport trunk → trunk (Aruba)',
                'priority'           => 10,
                'source_description' => "interface {iface}\n switchport mode trunk\n switchport trunk allowed vlan {list}\n switchport trunk native vlan {id} — trunk IOS",
                'target_template'    => "interface {iface}\n    no routing\n    vlan trunk native {native_id}\n    vlan trunk allowed {vlan_list}",
                'target_notes'       => 'Aruba OS-CX soporta native VLAN en trunk directamente. Si trunk allowed vlan all, usar: vlan trunk allowed all',
            ],
            [
                'feature_id'         => $features['lacp'] ?? null,
                'rule_name'          => 'channel-group → lag (Aruba)',
                'priority'           => 10,
                'source_description' => "interface {iface}\n channel-group {id} mode active — miembro LAG en IOS",
                'target_template'    => "interface lag {id}\n    no routing\n    vlan trunk native 1\n    lacp mode active\n\ninterface {iface}\n    lag {id}",
                'target_notes'       => 'En Aruba OS-CX la interfaz LAG se crea explícitamente y las interfaces físicas se unen con "lag {id}". El ID del LAG puede coincidir con el channel-group de IOS.',
            ],
            [
                'feature_id'         => $features['vrrp'] ?? null,
                'rule_name'          => 'HSRP → VRRP (Aruba)',
                'priority'           => 10,
                'source_description' => "interface Vlan{id}\n standby {group} ip {vip}\n standby {group} priority {prio}\n standby {group} preempt — HSRP en IOS",
                'target_template'    => "interface vlan {id}\n    vrrp {vrid} address-family ipv4\n        priority {priority}\n        preempt\n        address {vip} primary",
                'target_notes'       => 'Aruba OS-CX implementa VRRP v2/v3 nativo. La sintaxis es diferente a EXOS — se configura dentro de la interfaz VLAN. El VRID puede ser el mismo que el grupo HSRP.',
            ],
            [
                'feature_id'         => $features['ospf'] ?? null,
                'rule_name'          => 'router ospf → router ospf (Aruba)',
                'priority'           => 10,
                'source_description' => "router ospf {pid}\n router-id {rid}\n network {net} {wildcard} area {area} — OSPF en IOS",
                'target_template'    => "router ospf {pid}\n    router-id {router_id}\n\ninterface vlan {id}\n    ip ospf {pid} area {area}",
                'target_notes'       => 'Aruba OS-CX usa una sintaxis similar a IOS para OSPF, pero el comando network se reemplaza por ip ospf dentro de la interfaz VLAN. El process-ID se mantiene.',
            ],
            [
                'feature_id'         => $features['ntp'] ?? null,
                'rule_name'          => 'ntp server → ntp server (Aruba)',
                'priority'           => 10,
                'source_description' => "ntp server {ip} — NTP client en IOS",
                'target_template'    => "ntp server {server_ip} iburst\nntp enable",
                'target_notes'       => 'Aruba OS-CX soporta NTP completo con sintaxis similar a IOS. El parámetro iburst acelera la sincronización inicial.',
            ],
            [
                'feature_id'         => $features['snmp'] ?? null,
                'rule_name'          => 'snmp-server → snmp-server (Aruba)',
                'priority'           => 10,
                'source_description' => "snmp-server community {string} RO\nsnmp-server location {loc} — SNMPv2c en IOS",
                'target_template'    => "snmp-server community {string}\nsnmp-server system-location \"{location}\"\nsnmp-server system-contact \"{contact}\"",
                'target_notes'       => 'Aruba OS-CX tiene sintaxis SNMPv2c muy similar a IOS. Para SNMPv3 la sintaxis también es compatible.',
            ],

        ];

        foreach ($rules as $rule) {
            ConversionRule::firstOrCreate(
                [
                    'source_vendor_id' => $srcId,
                    'target_vendor_id' => $dstId,
                    'rule_name'        => $rule['rule_name'],
                ],
                array_merge($rule, [
                    'source_vendor_id' => $srcId,
                    'target_vendor_id' => $dstId,
                    'active'           => true,
                ])
            );
        }
    }

    // ═══════════════════════════════════════════════════════════════════
    // EXTREME EXOS → CISCO IOS
    // ═══════════════════════════════════════════════════════════════════

    private function seedExosToCisco(int $srcId, int $dstId, array $features): void
    {
        $rules = [

            [
                'feature_id'         => $features['management'] ?? null,
                'rule_name'          => 'sys-name → hostname',
                'priority'           => 10,
                'source_description' => "configure sys-name {name} — nombre del sistema en EXOS",
                'target_template'    => "hostname {name}",
                'target_notes'       => 'Conversión directa. Sin restricciones adicionales.',
            ],
            [
                'feature_id'         => $features['vlan'] ?? null,
                'rule_name'          => 'create vlan tag → vlan database',
                'priority'           => 10,
                'source_description' => "create vlan {name} tag {id} — creación de VLAN con tag en EXOS",
                'target_template'    => "vlan {id}\n name {name}",
                'target_notes'       => 'La VLAN Default de EXOS (tag 1) equivale a "vlan 1" en IOS. Nombres de VLAN con guión bajo pueden traducirse con espacio si se desea.',
            ],
            [
                'feature_id'         => $features['vlan'] ?? null,
                'rule_name'          => 'vlan ipaddress → interface vlan / ip address',
                'priority'           => 10,
                'source_description' => "configure vlan {name} ipaddress {ip}/{prefix} — IP de VLAN en EXOS",
                'target_template'    => "interface Vlan{id}\n ip address {ip} {mask}\n no shutdown",
                'target_notes'       => 'Convertir prefijo CIDR a máscara: /24 → 255.255.255.0. Identificar el ID de VLAN a partir del nombre.',
            ],
            [
                'feature_id'         => $features['trunk-access'] ?? $features['vlan'] ?? null,
                'rule_name'          => 'vlan add ports untagged → switchport access',
                'priority'           => 10,
                'source_description' => "configure vlan {name} add ports {port} untagged — puerto de acceso en EXOS",
                'target_template'    => "interface {iface}\n switchport mode access\n switchport access vlan {id}\n spanning-tree portfast",
                'target_notes'       => 'El puerto EXOS (1, 2, 1:1, 1:2) se debe mapear a la nomenclatura IOS (Fa0/1, Gi1/0/1 según el modelo destino). Solicitar al usuario el mapeo de puertos.',
            ],
            [
                'feature_id'         => $features['trunk-access'] ?? $features['vlan'] ?? null,
                'rule_name'          => 'vlan add ports tagged → switchport trunk',
                'priority'           => 10,
                'source_description' => "configure vlan {name} add ports {port} tagged — puerto trunk en EXOS",
                'target_template'    => "interface {iface}\n switchport mode trunk\n switchport trunk allowed vlan add {id}",
                'target_notes'       => 'Si múltiples VLANs tienen el mismo puerto como tagged, consolidar en una sola interfaz IOS con "switchport trunk allowed vlan" en secuencia o lista.',
            ],
            [
                'feature_id'         => $features['lacp'] ?? null,
                'rule_name'          => 'sharing → channel-group',
                'priority'           => 10,
                'source_description' => "enable sharing {master_port} grouping {port_list} algorithm {alg} lacp — LAG LACP en EXOS",
                'target_template'    => "# Para cada puerto en el grupo:\ninterface {iface}\n channel-group {id} mode active\n\n# Interfaz Port-Channel:\ninterface Port-channel{id}\n description LAG_{master_port}",
                'target_notes'       => 'El master port EXOS se puede usar como ID del Port-Channel IOS. Verificar el algoritmo de balanceo: address-based L3_L4 en EXOS → "port-channel load-balance src-dst-mixed-ip-port" en IOS.',
            ],
            [
                'feature_id'         => $features['ospf'] ?? null,
                'rule_name'          => 'configure ospf → router ospf',
                'priority'           => 10,
                'source_description' => "enable ospf\nconfigure ospf routerid {rid}\nconfigure ospf add vlan {name} area {area} — OSPF en EXOS",
                'target_template'    => "router ospf 1\n router-id {router_id}\n\n# Por cada VLAN con OSPF habilitado:\ninterface Vlan{id}\n ip ospf 1 area {area}",
                'target_notes'       => 'El process-ID en IOS es arbitrario — usar 1 como valor por defecto si no se especifica uno particular.',
            ],
            [
                'feature_id'         => $features['static-routing'] ?? $features['routing'] ?? null,
                'rule_name'          => 'iproute add → ip route',
                'priority'           => 10,
                'source_description' => "configure iproute add {network}/{prefix} {nexthop}\nconfigure iproute add default {gw} — rutas estáticas en EXOS",
                'target_template'    => "ip route {network} {mask} {nexthop}\n# Ruta por defecto:\nip route 0.0.0.0 0.0.0.0 {gateway}",
                'target_notes'       => 'Convertir prefijo CIDR a máscara de subred para IOS. iproute add default {gw} → ip route 0.0.0.0 0.0.0.0 {gw}.',
            ],

        ];

        foreach ($rules as $rule) {
            ConversionRule::firstOrCreate(
                [
                    'source_vendor_id' => $srcId,
                    'target_vendor_id' => $dstId,
                    'rule_name'        => $rule['rule_name'],
                ],
                array_merge($rule, [
                    'source_vendor_id' => $srcId,
                    'target_vendor_id' => $dstId,
                    'active'           => true,
                ])
            );
        }
    }
}
