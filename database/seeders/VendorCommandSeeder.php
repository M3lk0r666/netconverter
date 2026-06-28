<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Feature;
use App\Models\Vendor;
use App\Models\VendorCommand;
use Illuminate\Database\Seeder;

/**
 * Migra los comandos del ExosCommandDictionary estático
 * a la tabla vendor_commands normalizada.
 *
 * Solo se siembran comandos para extreme-exos en este sprint.
 * Los demás vendors se completarán en sprints posteriores
 * conforme se implementen sus parsers.
 */
class VendorCommandSeeder extends Seeder
{
    public function run(): void
    {
        $exosVendor = Vendor::where('slug', 'extreme-exos')->first();

        if (! $exosVendor) {
            $this->command->error('Vendor extreme-exos no encontrado. Ejecuta VendorSeeder primero.');
            return;
        }

        // Map slug → feature model (cargado una vez)
        $featureMap = Feature::pluck('id', 'slug')->toArray();

        $commandsByFeature = $this->getExosCommands();
        $count = 0;

        foreach ($commandsByFeature as $featureSlug => $commands) {
            $featureId = $featureMap[$featureSlug] ?? null;

            if (! $featureId) {
                $this->command->warn("Feature '{$featureSlug}' no encontrada — skip");
                continue;
            }

            foreach ($commands as $cmd) {
                VendorCommand::updateOrCreate(
                    [
                        'vendor_id'  => $exosVendor->id,
                        'feature_id' => $featureId,
                        'intent'     => $cmd['intent'],
                    ],
                    [
                        'syntax'  => $cmd['syntax'],
                        'example' => $cmd['example'] ?? null,
                        'notes'   => $cmd['notes']   ?? null,
                        'active'  => true,
                    ]
                );
                $count++;
            }
        }

        $this->command->info("✓ VendorCommands EXOS sembrados: {$count}");
    }

    /**
     * Comandos EXOS organizados por feature slug.
     * Extraídos y reestructurados desde ExosCommandDictionary::get().
     *
     * @return array<string, array<int, array{intent: string, syntax: string, example?: string, notes?: string}>>
     */
    private function getExosCommands(): array
    {
        return [

            // ── VLANs ───────────────────────────────────────────────────────
            'vlan' => [
                [
                    'intent'  => 'Crear una VLAN con nombre y VID',
                    'syntax'  => 'create vlan <VLAN_NAME> tag <VID>',
                    'example' => 'create vlan USUARIOS tag 100',
                ],
                [
                    'intent'  => 'Crear VLAN sin tag (VLAN untagged de gestión)',
                    'syntax'  => 'create vlan <VLAN_NAME>',
                    'example' => 'create vlan Mgmt',
                ],
                [
                    'intent'  => 'Configurar descripción de una VLAN',
                    'syntax'  => 'configure vlan <VLAN_NAME> description "<DESCRIPTION>"',
                    'example' => 'configure vlan USUARIOS description "VLAN de usuarios corporativos"',
                ],
                [
                    'intent'  => 'Eliminar una VLAN',
                    'syntax'  => 'delete vlan <VLAN_NAME>',
                    'example' => 'delete vlan USUARIOS',
                ],
            ],

            // ── Puertos de Acceso ────────────────────────────────────────────
            'port-access' => [
                [
                    'intent'  => 'Agregar un puerto como untagged (acceso) a una VLAN',
                    'syntax'  => 'configure vlan <VLAN_NAME> add ports <PORT> untagged',
                    'example' => 'configure vlan USUARIOS add ports 1 untagged',
                    'notes'   => 'Un puerto solo puede pertenecer a una VLAN como untagged.',
                ],
                [
                    'intent'  => 'Agregar rango de puertos untagged a una VLAN',
                    'syntax'  => 'configure vlan <VLAN_NAME> add ports <PORT_START>-<PORT_END> untagged',
                    'example' => 'configure vlan USUARIOS add ports 1-24 untagged',
                ],
                [
                    'intent'  => 'Remover un puerto untagged de una VLAN',
                    'syntax'  => 'configure vlan <VLAN_NAME> delete ports <PORT>',
                    'example' => 'configure vlan USUARIOS delete ports 1',
                ],
                [
                    'intent'  => 'Habilitar un puerto',
                    'syntax'  => 'enable port <PORT>',
                    'example' => 'enable port 1',
                ],
                [
                    'intent'  => 'Deshabilitar un puerto',
                    'syntax'  => 'disable port <PORT>',
                    'example' => 'disable port 1',
                ],
                [
                    'intent'  => 'Configurar descripción de un puerto',
                    'syntax'  => 'configure port <PORT> display-string "<DESCRIPTION>"',
                    'example' => 'configure port 1 display-string "PC_Usuario_01"',
                ],
                [
                    'intent'  => 'Configurar velocidad y dúplex de un puerto',
                    'syntax'  => 'configure port <PORT> auto off speed <SPEED> duplex <DUPLEX>',
                    'example' => 'configure port 1 auto off speed 1000 duplex full',
                ],
                [
                    'intent'  => 'Habilitar auto-negociación en un puerto',
                    'syntax'  => 'configure port <PORT> auto on',
                    'example' => 'configure port 1 auto on',
                ],
            ],

            // ── Puertos Trunk ───────────────────────────────────────────────
            'port-trunk' => [
                [
                    'intent'  => 'Agregar un puerto como tagged (trunk) a una VLAN',
                    'syntax'  => 'configure vlan <VLAN_NAME> add ports <PORT> tagged',
                    'example' => 'configure vlan USUARIOS add ports 25 tagged',
                    'notes'   => 'Un puerto trunk puede pertenecer a múltiples VLANs como tagged.',
                ],
                [
                    'intent'  => 'Agregar rango de puertos tagged a una VLAN',
                    'syntax'  => 'configure vlan <VLAN_NAME> add ports <PORT_START>-<PORT_END> tagged',
                    'example' => 'configure vlan USUARIOS add ports 25-26 tagged',
                ],
                [
                    'intent'  => 'Agregar puerto del grupo LAG como tagged a una VLAN',
                    'syntax'  => 'configure vlan <VLAN_NAME> add ports <SHARING_PORT> tagged',
                    'example' => 'configure vlan USUARIOS add ports 25 tagged',
                    'notes'   => 'Cuando se usa sharing/LAG, se usa el puerto master del grupo.',
                ],
            ],

            // ── LACP / Link Aggregation ─────────────────────────────────────
            'lacp' => [
                [
                    'intent'  => 'Habilitar sharing (LAG) en un puerto master con LACP',
                    'syntax'  => 'enable sharing <MASTER_PORT> grouping <PORT_LIST> algorithm address-based L2 lacp',
                    'example' => 'enable sharing 25 grouping 25,26 algorithm address-based L2 lacp',
                    'notes'   => 'El primer puerto es el master. Los demás son miembros del LAG.',
                ],
                [
                    'intent'  => 'Habilitar sharing estático (sin LACP)',
                    'syntax'  => 'enable sharing <MASTER_PORT> grouping <PORT_LIST> algorithm address-based L2',
                    'example' => 'enable sharing 25 grouping 25,26 algorithm address-based L2',
                ],
                [
                    'intent'  => 'Deshabilitar un LAG (sharing)',
                    'syntax'  => 'disable sharing <MASTER_PORT>',
                    'example' => 'disable sharing 25',
                ],
                [
                    'intent'  => 'Configurar descripción en el puerto LAG master',
                    'syntax'  => 'configure port <MASTER_PORT> display-string "<DESCRIPTION>"',
                    'example' => 'configure port 25 display-string "LAG_UPLINK_SW02"',
                ],
            ],

            // ── MLAG ───────────────────────────────────────────────────────
            'mlag' => [
                [
                    'intent'  => 'Habilitar MLAG en el switch',
                    'syntax'  => 'enable mlag',
                    'example' => 'enable mlag',
                ],
                [
                    'intent'  => 'Configurar el peer de MLAG (ISC)',
                    'syntax'  => 'configure mlag peer "<PEER_NAME>" ipaddress <PEER_IP> vr <VR_NAME>',
                    'example' => 'configure mlag peer "SW-MLAG-PEER" ipaddress 10.0.0.2 vr VR-Default',
                ],
                [
                    'intent'  => 'Agregar un puerto al MLAG como puerto ISC',
                    'syntax'  => 'configure mlag peer "<PEER_NAME>" add control vlan <VLAN_NAME> link <ISC_PORT>',
                    'example' => 'configure mlag peer "SW-MLAG-PEER" add control vlan MLAG-ISC link 49',
                ],
                [
                    'intent'  => 'Agregar un puerto LAG al grupo MLAG',
                    'syntax'  => 'configure mlag peer "<PEER_NAME>" add <MLAG_ID> sharing <MASTER_PORT>',
                    'example' => 'configure mlag peer "SW-MLAG-PEER" add 1 sharing 25',
                ],
            ],

            // ── STP / RSTP ─────────────────────────────────────────────────
            'stp-rstp' => [
                [
                    'intent'  => 'Habilitar RSTP en el dominio STP por defecto',
                    'syntax'  => 'configure stpd s0 mode dot1w',
                    'example' => 'configure stpd s0 mode dot1w',
                    'notes'   => 'dot1w = IEEE 802.1w (RSTP). El dominio s0 es el predeterminado en EXOS.',
                ],
                [
                    'intent'  => 'Agregar un puerto al dominio STP con tipo de link auto',
                    'syntax'  => 'configure stpd s0 add ports <PORT> auto-edge true edge-safeguard enable',
                    'example' => 'configure stpd s0 add ports 1 auto-edge true edge-safeguard enable',
                ],
                [
                    'intent'  => 'Habilitar STP en el dominio',
                    'syntax'  => 'enable stpd s0',
                    'example' => 'enable stpd s0',
                ],
                [
                    'intent'  => 'Configurar prioridad del bridge en el dominio STP',
                    'syntax'  => 'configure stpd s0 priority <PRIORITY>',
                    'example' => 'configure stpd s0 priority 4096',
                    'notes'   => 'Valores válidos: 0, 4096, 8192, 12288, 16384, 20480, 24576, 28672, 32768, 36864, 40960, 45056, 49152, 53248, 57344, 61440.',
                ],
                [
                    'intent'  => 'Configurar un puerto como edge port (equivalente a portfast)',
                    'syntax'  => 'configure stpd s0 ports edge-safeguard enable <PORT>',
                    'example' => 'configure stpd s0 ports edge-safeguard enable 1',
                ],
                [
                    'intent'  => 'Asociar una VLAN al dominio STP',
                    'syntax'  => 'configure stpd s0 add vlan <VLAN_NAME> ports <PORT> dot1d',
                    'example' => 'configure stpd s0 add vlan USUARIOS ports 1 dot1d',
                ],
            ],

            // ── MSTP ────────────────────────────────────────────────────────
            'stp-mstp' => [
                [
                    'intent'  => 'Crear un dominio MSTP y configurar modo MSTP',
                    'syntax'  => 'create stpd <STPD_NAME>
configure stpd <STPD_NAME> mode mstp cist',
                    'example' => 'create stpd MST0
configure stpd MST0 mode mstp cist',
                    'notes'   => 'CIST = Common and Internal Spanning Tree. Usar para el dominio raíz MSTP.',
                ],
                [
                    'intent'  => 'Configurar región y revisión MSTP',
                    'syntax'  => 'configure mstp region <REGION_NAME>
configure mstp revision <REVISION>',
                    'example' => 'configure mstp region EMPRESA
configure mstp revision 1',
                ],
                [
                    'intent'  => 'Crear instancia MSTI y asociar VLANs',
                    'syntax'  => 'create stpd <MSTI_NAME>
configure stpd <MSTI_NAME> mode mstp msti <INSTANCE_ID>
configure stpd <MSTI_NAME> add vlan <VLAN_NAME>',
                    'example' => 'create stpd MSTI1
configure stpd MSTI1 mode mstp msti 1
configure stpd MSTI1 add vlan USUARIOS',
                ],
                [
                    'intent'  => 'Configurar prioridad en una instancia MSTI',
                    'syntax'  => 'configure stpd <MSTI_NAME> priority <PRIORITY>',
                    'example' => 'configure stpd MSTI1 priority 4096',
                ],
            ],

            // ── Port Security ───────────────────────────────────────────────
            'port-security' => [
                [
                    'intent'  => 'Limitar número de MACs en un puerto (equivalente a port-security maximum)',
                    'syntax'  => 'configure port <PORT> mac-limit <MAX_MACS>',
                    'example' => 'configure port 1 mac-limit 5',
                    'notes'   => 'EXOS no tiene sticky-MAC. El límite aplica al número de MACs aprendidas.',
                ],
                [
                    'intent'  => 'Habilitar acción de bloqueo cuando se excede el límite de MACs',
                    'syntax'  => 'configure port <PORT> mac-limit action blackhole',
                    'example' => 'configure port 1 mac-limit action blackhole',
                ],
                [
                    'intent'  => 'Habilitar FDB static lock (MAC estática en VLAN y puerto)',
                    'syntax'  => 'create fdb <MAC_ADDRESS> vlan <VLAN_NAME> port <PORT>',
                    'example' => 'create fdb 00:11:22:33:44:55 vlan USUARIOS port 1',
                ],
            ],

            // ── Storm Control ───────────────────────────────────────────────
            'storm-control' => [
                [
                    'intent'  => 'Configurar límite de broadcast por puerto en PPS',
                    'syntax'  => 'configure port <PORT> rate-limit flood broadcast packets-per-second <RATE>',
                    'example' => 'configure port 1 rate-limit flood broadcast packets-per-second 1000',
                ],
                [
                    'intent'  => 'Configurar límite de multicast por puerto',
                    'syntax'  => 'configure port <PORT> rate-limit flood multicast packets-per-second <RATE>',
                    'example' => 'configure port 1 rate-limit flood multicast packets-per-second 500',
                ],
                [
                    'intent'  => 'Configurar límite de unknown-unicast por puerto',
                    'syntax'  => 'configure port <PORT> rate-limit flood unknown-destmac packets-per-second <RATE>',
                    'example' => 'configure port 1 rate-limit flood unknown-destmac packets-per-second 500',
                ],
            ],

            // ── LLDP ────────────────────────────────────────────────────────
            'lldp' => [
                [
                    'intent'  => 'Habilitar LLDP globalmente',
                    'syntax'  => 'enable lldp ports all',
                    'example' => 'enable lldp ports all',
                ],
                [
                    'intent'  => 'Configurar LLDP en un puerto específico',
                    'syntax'  => 'enable lldp ports <PORT>',
                    'example' => 'enable lldp ports 1',
                ],
                [
                    'intent'  => 'Configurar intervalo de transmisión LLDP',
                    'syntax'  => 'configure lldp timer <SECONDS>',
                    'example' => 'configure lldp timer 30',
                ],
            ],

            // ── Stacking ────────────────────────────────────────────────────
            'stacking' => [
                [
                    'intent'  => 'Habilitar stacking en el switch',
                    'syntax'  => 'enable stacking',
                    'example' => 'enable stacking',
                    'notes'   => 'Requiere reinicio. Los puertos de stack son físicos (no configurables en todos los modelos).',
                ],
                [
                    'intent'  => 'Configurar slot ID del switch en el stack',
                    'syntax'  => 'configure stacking node-address <MAC> slot-number <SLOT>',
                    'example' => 'configure stacking node-address 00:04:96:AA:BB:CC slot-number 1',
                ],
                [
                    'intent'  => 'Configurar el número de miembros del stack',
                    'syntax'  => 'configure stacking protocol enhanced-protocol',
                    'example' => 'configure stacking protocol enhanced-protocol',
                ],
            ],

            // ── Rutas Estáticas ─────────────────────────────────────────────
            'routing-static' => [
                [
                    'intent'  => 'Agregar ruta estática',
                    'syntax'  => 'configure iproute add <NETWORK> <MASK> <NEXTHOP>',
                    'example' => 'configure iproute add 10.1.0.0 255.255.0.0 10.0.0.1',
                ],
                [
                    'intent'  => 'Agregar ruta por defecto (default route)',
                    'syntax'  => 'configure iproute add default <NEXTHOP>',
                    'example' => 'configure iproute add default 10.0.0.1',
                ],
                [
                    'intent'  => 'Agregar ruta estática con VR específico',
                    'syntax'  => 'configure iproute add <NETWORK> <MASK> <NEXTHOP> vr <VR_NAME>',
                    'example' => 'configure iproute add 192.168.1.0 255.255.255.0 10.0.0.1 vr VR-Default',
                ],
                [
                    'intent'  => 'Eliminar ruta estática',
                    'syntax'  => 'configure iproute delete <NETWORK> <MASK> <NEXTHOP>',
                    'example' => 'configure iproute delete 10.1.0.0 255.255.0.0 10.0.0.1',
                ],
            ],

            // ── OSPF ────────────────────────────────────────────────────────
            'ospf' => [
                [
                    'intent'  => 'Crear proceso OSPF y configurar router-ID',
                    'syntax'  => 'create ospf area <AREA_ID>
configure ospf routerid <ROUTER_ID>',
                    'example' => 'create ospf area 0.0.0.0
configure ospf routerid 1.1.1.1',
                ],
                [
                    'intent'  => 'Agregar VLAN a OSPF en un área',
                    'syntax'  => 'configure ospf add vlan <VLAN_NAME> area <AREA_ID>',
                    'example' => 'configure ospf add vlan CORE area 0.0.0.0',
                ],
                [
                    'intent'  => 'Habilitar OSPF',
                    'syntax'  => 'enable ospf',
                    'example' => 'enable ospf',
                ],
                [
                    'intent'  => 'Configurar costo OSPF en una VLAN',
                    'syntax'  => 'configure ospf vlan <VLAN_NAME> cost <COST>',
                    'example' => 'configure ospf vlan CORE cost 10',
                ],
            ],

            // ── VRRP ────────────────────────────────────────────────────────
            'vrrp' => [
                [
                    'intent'  => 'Crear VRRP en una VLAN con VIP',
                    'syntax'  => 'create vrrp vlan <VLAN_NAME> vrid <VRID>
configure vrrp vlan <VLAN_NAME> vrid <VRID> add <VIRTUAL_IP>',
                    'example' => 'create vrrp vlan USUARIOS vrid 10
configure vrrp vlan USUARIOS vrid 10 add 192.168.1.254',
                ],
                [
                    'intent'  => 'Configurar prioridad VRRP',
                    'syntax'  => 'configure vrrp vlan <VLAN_NAME> vrid <VRID> priority <PRIORITY>',
                    'example' => 'configure vrrp vlan USUARIOS vrid 10 priority 110',
                    'notes'   => 'Prioridad por defecto: 100. El router con mayor prioridad es el master.',
                ],
                [
                    'intent'  => 'Habilitar VRRP en la VLAN',
                    'syntax'  => 'enable vrrp vlan <VLAN_NAME> vrid <VRID>',
                    'example' => 'enable vrrp vlan USUARIOS vrid 10',
                ],
            ],

            // ── DHCP Relay ──────────────────────────────────────────────────
            'dhcp-relay' => [
                [
                    'intent'  => 'Configurar DHCP relay en una VLAN hacia servidor',
                    'syntax'  => 'configure bootprelay add <DHCP_SERVER_IP>
enable bootprelay ipv4 vlan <VLAN_NAME>',
                    'example' => 'configure bootprelay add 10.0.1.10
enable bootprelay ipv4 vlan USUARIOS',
                ],
                [
                    'intent'  => 'Deshabilitar DHCP relay en una VLAN',
                    'syntax'  => 'disable bootprelay ipv4 vlan <VLAN_NAME>',
                    'example' => 'disable bootprelay ipv4 vlan USUARIOS',
                ],
            ],

            // ── SVI / Interfaces VLAN ───────────────────────────────────────
            'svi' => [
                [
                    'intent'  => 'Asignar dirección IP a una VLAN (interfaz L3)',
                    'syntax'  => 'configure vlan <VLAN_NAME> ipaddress <IP> <MASK>',
                    'example' => 'configure vlan USUARIOS ipaddress 192.168.100.1 255.255.255.0',
                ],
                [
                    'intent'  => 'Habilitar IP forwarding en una VLAN',
                    'syntax'  => 'enable ipforwarding vlan <VLAN_NAME>',
                    'example' => 'enable ipforwarding vlan USUARIOS',
                ],
                [
                    'intent'  => 'Eliminar dirección IP de una VLAN',
                    'syntax'  => 'configure vlan <VLAN_NAME> ipaddress delete <IP> <MASK>',
                    'example' => 'configure vlan USUARIOS ipaddress delete 192.168.100.1 255.255.255.0',
                ],
            ],

            // ── SNMP ────────────────────────────────────────────────────────
            'snmp' => [
                [
                    'intent'  => 'Configurar comunidad SNMP v2c de solo lectura',
                    'syntax'  => 'configure snmp add community readonly <COMMUNITY>',
                    'example' => 'configure snmp add community readonly public',
                ],
                [
                    'intent'  => 'Configurar comunidad SNMP v2c de lectura/escritura',
                    'syntax'  => 'configure snmp add community readwrite <COMMUNITY>',
                    'example' => 'configure snmp add community readwrite private',
                ],
                [
                    'intent'  => 'Agregar trap receiver SNMP',
                    'syntax'  => 'configure snmp add trapreceiver <IP> community <COMMUNITY>',
                    'example' => 'configure snmp add trapreceiver 10.0.0.5 community public',
                ],
                [
                    'intent'  => 'Configurar información del sistema SNMP',
                    'syntax'  => 'configure snmp sysContact "<CONTACT>"
configure snmp sysLocation "<LOCATION>"',
                    'example' => 'configure snmp sysContact "admin@empresa.com"
configure snmp sysLocation "Rack A1 - DC Principal"',
                ],
                [
                    'intent'  => 'Habilitar SNMP',
                    'syntax'  => 'enable snmp access',
                    'example' => 'enable snmp access',
                ],
            ],

            // ── NTP ─────────────────────────────────────────────────────────
            'ntp' => [
                [
                    'intent'  => 'Agregar servidor NTP',
                    'syntax'  => 'configure ntp server add <NTP_SERVER_IP>',
                    'example' => 'configure ntp server add 10.0.0.1',
                ],
                [
                    'intent'  => 'Habilitar NTP',
                    'syntax'  => 'enable ntp',
                    'example' => 'enable ntp',
                ],
                [
                    'intent'  => 'Configurar zona horaria',
                    'syntax'  => 'configure timezone name <TIMEZONE_NAME> <OFFSET_HOURS> <OFFSET_MINUTES>',
                    'example' => 'configure timezone name CST -6 0',
                ],
            ],

            // ── Syslog ──────────────────────────────────────────────────────
            'syslog' => [
                [
                    'intent'  => 'Agregar servidor syslog remoto',
                    'syntax'  => 'configure syslog add <SYSLOG_SERVER_IP>:<PORT> <VR_NAME> <SEVERITY>',
                    'example' => 'configure syslog add 10.0.0.5:514 VR-Default local7',
                ],
                [
                    'intent'  => 'Habilitar syslog',
                    'syntax'  => 'enable syslog',
                    'example' => 'enable syslog',
                ],
                [
                    'intent'  => 'Configurar nivel de severidad del syslog',
                    'syntax'  => 'configure log filter DefaultFilter add severity <SEVERITY>',
                    'example' => 'configure log filter DefaultFilter add severity Warning',
                ],
            ],

            // ── SSH ─────────────────────────────────────────────────────────
            'ssh' => [
                [
                    'intent'  => 'Habilitar servidor SSH v2',
                    'syntax'  => 'enable ssh2',
                    'example' => 'enable ssh2',
                ],
                [
                    'intent'  => 'Generar clave RSA para SSH',
                    'syntax'  => 'configure ssh2 key',
                    'example' => 'configure ssh2 key',
                    'notes'   => 'Se genera interactivamente. Puede tomar algunos segundos.',
                ],
                [
                    'intent'  => 'Configurar timeout de sesión idle (en minutos)',
                    'syntax'  => 'configure idletimeout <MINUTES>',
                    'example' => 'configure idletimeout 30',
                ],
                [
                    'intent'  => 'Crear usuario de gestión con contraseña',
                    'syntax'  => 'create account admin <USERNAME> <PASSWORD>',
                    'example' => 'create account admin netadmin',
                    'notes'   => 'La contraseña se solicita interactivamente si no se especifica.',
                ],
            ],

            // ── Hostname ─────────────────────────────────────────────────────
            'hostname' => [
                [
                    'intent'  => 'Configurar el nombre del switch (hostname)',
                    'syntax'  => 'configure snmp sysName "<HOSTNAME>"',
                    'example' => 'configure snmp sysName "SW-ACCESS-01"',
                    'notes'   => 'En EXOS el hostname se configura vía SNMP sysName o con "configure sys-recovery-level".',
                ],
                [
                    'intent'  => 'Configurar el banner de login',
                    'syntax'  => 'configure banner login "
<BANNER_TEXT>
"',
                    'example' => 'configure banner login "
**** ACCESO RESTRINGIDO ****
Solo personal autorizado.
"',
                ],
            ],

            // ── QoS ─────────────────────────────────────────────────────────
            'qos' => [
                [
                    'intent'  => 'Habilitar 802.1p QoS en un puerto',
                    'syntax'  => 'configure qos type 802.1p',
                    'example' => 'configure qos type 802.1p',
                ],
                [
                    'intent'  => 'Asignar perfil QoS a un puerto',
                    'syntax'  => 'configure port <PORT> qosprofile <QOS_PROFILE>',
                    'example' => 'configure port 1 qosprofile QP8',
                ],
                [
                    'intent'  => 'Crear un perfil QoS con ancho de banda mínimo',
                    'syntax'  => 'create qosprofile <QOS_NAME>
configure qosprofile <QOS_NAME> minbw <MIN_PERCENT> maxbw <MAX_PERCENT> priority <PRIORITY>',
                    'example' => 'create qosprofile VOIP
configure qosprofile VOIP minbw 30 maxbw 100 priority high',
                ],
            ],

            // ── AAA ─────────────────────────────────────────────────────────
            'aaa' => [
                [
                    'intent'  => 'Configurar servidor RADIUS para autenticación',
                    'syntax'  => 'configure radius server <INDEX> <SERVER_IP> <PORT> client-ip <CLIENT_IP> shared-secret <SECRET> vr <VR>',
                    'example' => 'configure radius server 1 10.0.0.10 1812 client-ip 10.0.0.1 shared-secret mysecret vr VR-Default',
                ],
                [
                    'intent'  => 'Habilitar autenticación RADIUS para CLI',
                    'syntax'  => 'enable radius
enable radius mgmt-access',
                    'example' => 'enable radius
enable radius mgmt-access',
                ],
                [
                    'intent'  => 'Configurar servidor TACACS+ primario',
                    'syntax'  => 'configure tacacs server <INDEX> <SERVER_IP> <PORT> client-ip <CLIENT_IP> shared-secret <SECRET>',
                    'example' => 'configure tacacs server 1 10.0.0.20 49 client-ip 10.0.0.1 shared-secret tacacs123',
                ],
                [
                    'intent'  => 'Habilitar TACACS+',
                    'syntax'  => 'enable tacacs
enable tacacs mgmt-access',
                    'example' => 'enable tacacs
enable tacacs mgmt-access',
                ],
            ],

            // ── ACL (Policy files) ──────────────────────────────────────────
            'acl' => [
                [
                    'intent'  => 'Aplicar un archivo de política ACL a un puerto',
                    'syntax'  => 'configure access-list <POLICY_FILE>.pol ports <PORT> ingress',
                    'example' => 'configure access-list block_telnet.pol ports 1 ingress',
                    'notes'   => 'Los archivos .pol deben crearse y cargarse primero. Ver documentación de policy files.',
                ],
                [
                    'intent'  => 'Aplicar una ACL a una VLAN',
                    'syntax'  => 'configure access-list <POLICY_FILE>.pol vlan <VLAN_NAME> ingress',
                    'example' => 'configure access-list security_acl.pol vlan USUARIOS ingress',
                ],
                [
                    'intent'  => 'Refrescar/recargar un archivo de política ACL',
                    'syntax'  => 'refresh policy <POLICY_FILE>',
                    'example' => 'refresh policy block_telnet',
                ],
            ],
        ];
    }
}
