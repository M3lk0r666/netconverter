<?php

declare(strict_types=1);

namespace App\Parsers;

use App\NetworkModel\NetworkDevice;
use App\NetworkModel\Entities\{
    VLAN,
    NetworkInterface,
    LAGGroup,
    STPConfig,
    STPInstance,
    Route,
    ServiceConfig,
    ManagementConfig,
    HSRPGroup,
    ACL,
    ACLEntry,
    VRFConfig,
    QoSClassMap,
    QoSPolicyClass,
    QoSPolicy
};
use App\Parsers\Contracts\ConfigParserInterface;
use App\Parsers\Concerns\ExpandsVlanRanges;

/**
 * Parser para configuraciones Cisco IOS y IOS-XE.
 *
 * Implementa una máquina de estados (state machine) que procesa
 * la configuración línea a línea, reconociendo los bloques de IOS
 * delimitados por indentación y el separador `!`.
 *
 * Bloques soportados:
 *   - hostname
 *   - vlan <id>
 *   - interface <name>
 *   - spanning-tree (global)
 *   - spanning-tree mst configuration
 *   - router ospf <pid>
 *   - router bgp <asn>
 *   - ip route (rutas estáticas)
 *   - snmp-server, ntp, logging, aaa, radius, tacacs
 *   - line vty (SSH/Telnet)
 *   - username
 */
class CiscoIOSParser implements ConfigParserInterface
{
    use ExpandsVlanRanges;

    // ─── Constantes de estado ─────────────────────────────────────
    private const STATE_GLOBAL       = 'global';
    private const STATE_VLAN         = 'vlan';
    private const STATE_INTERFACE    = 'interface';
    private const STATE_OSPF         = 'ospf';
    private const STATE_BGP          = 'bgp';
    private const STATE_MST          = 'mst';
    private const STATE_LINE         = 'line';
    private const STATE_AAA_GROUP    = 'aaa_group';
    private const STATE_RADIUS       = 'radius_server';
    private const STATE_TACACS       = 'tacacs_server';
    // Nuevos estados: ACL / VRF / QoS
    private const STATE_ACL          = 'acl';
    private const STATE_VRF          = 'vrf';
    private const STATE_VRF_AF       = 'vrf_af';         // address-family dentro de VRF
    private const STATE_CLASSMAP     = 'classmap';
    private const STATE_POLICYMAP    = 'policymap';
    private const STATE_POLICY_CLASS = 'policy_class';   // bloque class dentro de policy-map

    // ─── Estado interno del parser ────────────────────────────────
    private NetworkDevice   $device;
    private string          $state       = self::STATE_GLOBAL;
    private ?VLAN           $currentVlan = null;
    private ?NetworkInterface $currentIface = null;
    private ?STPConfig      $stpConfig   = null;
    private ?STPInstance    $currentMstInstance = null;

    // Servicios en construcción
    private array $snmpCommunities  = [];
    private array $snmpTrapReceivers= [];
    private ?string $snmpContact    = null;
    private ?string $snmpLocation   = null;
    private array $ntpServers       = [];
    private array $syslogHosts      = [];
    private array $radiusServers    = [];
    private array $tacacsServers    = [];
    private ?string $currentRadiusName = null;
    private array $currentRadiusData   = [];
    private ?string $currentTacacsName = null;
    private array $currentTacacsData   = [];
    private int    $sshVersion      = 2;
    private ?int   $sshTimeout      = null;
    private array  $localUsers      = [];
    private ?string $domainName     = null;
    private array  $dnsServers      = [];
    private ?string $banner         = null;
    private bool   $passwordEncrypt = false;
    private array  $vtyConfig       = [];
    private bool   $aaaEnabled      = false;
    private string $authOrder       = 'radius local';
    private string $syslogLevel     = 'informational';

    // ACL en construcción
    private ?ACL   $currentACL      = null;
    private int    $aclSequence     = 10;   // auto-incremento para ACLs numbered sin secuencia

    // VRF en construcción
    private ?VRFConfig $currentVRF  = null;

    // QoS en construcción
    private ?QoSClassMap     $currentClassMap    = null;
    private ?QoSPolicy       $currentPolicyMap   = null;
    private ?QoSPolicyClass  $currentPolicyClass = null;

    // ─── Interface ────────────────────────────────────────────────

    public static function detect(string $rawConfig): bool
    {
        // Patrones característicos de IOS/IOS-XE
        $patterns = [
            '/^interface\s+(GigabitEthernet|FastEthernet|TenGigabitEthernet|HundredGigE)/m',
            '/^ip\s+route\s+\d+\.\d+\.\d+\.\d+/m',
            '/^spanning-tree\s+mode\s+(rapid-pvst|pvst|mst)/m',
            '/^switchport\s+(mode|access|trunk)/m',
            '/^channel-group\s+\d+\s+mode/m',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $rawConfig)) {
                return true;
            }
        }

        return false;
    }

    public function vendorSlug(): string
    {
        return 'cisco-ios';
    }

    // ─── Punto de entrada ─────────────────────────────────────────

    public function parse(string $rawConfig): NetworkDevice
    {
        $this->device = new NetworkDevice(detectedVendor: 'cisco-ios');
        $this->state  = self::STATE_GLOBAL;

        $lines = explode("\n", $this->preprocess($rawConfig));

        foreach ($lines as $line) {
            $this->processLine($line);
        }

        // Finalizar el último bloque abierto
        $this->finalizeCurrentBlock();

        // Post-procesamiento
        $this->buildLAGGroups();
        $this->buildVRFInterfaceMap();
        $this->buildServices();
        $this->buildManagement();

        if ($this->stpConfig !== null) {
            $this->device->stp = $this->stpConfig;
        }

        // Inferir rol si no está fijado manualmente
        $this->device->role = $this->device->inferRole();

        return $this->device;
    }

    // ─── Pre-procesamiento ────────────────────────────────────────

    /**
     * Limpia la configuración antes de parsear:
     *   - Elimina líneas de versión/timestamp
     *   - Normaliza fin de línea
     *   - Elimina comentarios con `!` al inicio de línea (separadores IOS)
     *     pero los PRESERVA como señal de fin de bloque
     */
    private function preprocess(string $config): string
    {
        // Normalizar CRLF
        $config = str_replace(["\r\n", "\r"], "\n", $config);

        // Eliminar líneas de cabecera comunes en show running-config
        $config = preg_replace('/^Building configuration\.\.\.\s*\n/m', '', $config);
        $config = preg_replace('/^Current configuration\s*:.*\n/m', '', $config);
        $config = preg_replace('/^!\s*Last configuration change.*/m', '', $config);
        $config = preg_replace('/^!\s*NVRAM config last updated.*/m', '', $config);
        $config = preg_replace('/^!\s*version\s+[\d.]+\s*$/m', '', $config);
        $config = preg_replace('/^!\s*$\n/m', "!\n", $config); // Normalizar separadores

        return $config;
    }

    // ─── Máquina de estados ───────────────────────────────────────

    private function processLine(string $line): void
    {
        // Detectar si la línea está indentada (pertenece al bloque actual)
        $trimmed  = rtrim($line);
        $stripped = ltrim($trimmed);
        $isIndented = $trimmed !== '' && ($trimmed[0] === ' ' || $trimmed[0] === "\t");

        // Separador de bloque `!` o línea `end` → cierra bloque actual
        if ($stripped === '!' || strtolower($stripped) === 'end') {
            $this->finalizeCurrentBlock();
            $this->state = self::STATE_GLOBAL;
            return;
        }

        // Línea vacía
        if ($stripped === '') {
            return;
        }

        // Despachar según estado
        if (! $isIndented) {
            // Línea de nivel superior: cierra bloque anterior y abre uno nuevo
            $this->finalizeCurrentBlock();
            $this->processGlobalLine($stripped);
        } else {
            // Línea indentada: pertenece al bloque activo
            $this->processBlockLine($stripped);
        }
    }

    // ─── Procesamiento de líneas globales ─────────────────────────

    private function processGlobalLine(string $line): void
    {
        // hostname
        if (preg_match('/^hostname\s+(.+)/i', $line, $m)) {
            $this->device->hostname = trim($m[1]);
            $this->state = self::STATE_GLOBAL;
            return;
        }

        // ip domain-name
        if (preg_match('/^ip\s+domain[-\s]name\s+(.+)/i', $line, $m)) {
            $this->domainName = trim($m[1]);
            return;
        }

        // ip name-server
        if (preg_match('/^ip\s+name[-\s]server\s+(.+)/i', $line, $m)) {
            foreach (preg_split('/\s+/', trim($m[1])) as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    $this->dnsServers[] = $ip;
                }
            }
            return;
        }

        // service password-encryption
        if (str_starts_with($line, 'service password-encryption')) {
            $this->passwordEncrypt = true;
            return;
        }

        // banner motd
        if (preg_match('/^banner\s+(motd|login|exec)\s+(.*)/i', $line, $m)) {
            $this->banner = trim($m[2], "^\x01\x03 \"'");
            return;
        }

        // vlan <id>
        if (preg_match('/^vlan\s+(\d+)$/i', $line, $m)) {
            $this->currentVlan = new VLAN(id: (int) $m[1]);
            $this->state = self::STATE_VLAN;
            return;
        }

        // interface <name>
        if (preg_match('/^interface\s+(.+)/i', $line, $m)) {
            $name = $this->normalizeInterfaceName(trim($m[1]));
            $this->currentIface = new NetworkInterface(name: $name);
            $this->detectInterfaceType($this->currentIface);
            $this->state = self::STATE_INTERFACE;
            return;
        }

        // spanning-tree mode
        if (preg_match('/^spanning-tree\s+mode\s+(\S+)/i', $line, $m)) {
            $this->ensureSTP();
            $this->stpConfig->mode = strtolower($m[1]); // pvst|rapid-pvst|mst|rstp
            return;
        }

        // spanning-tree portfast default
        if (preg_match('/^spanning-tree\s+portfast\s+default/i', $line)) {
            $this->ensureSTP();
            $this->stpConfig->portfastDefault = true;
            return;
        }

        // spanning-tree portfast bpduguard default
        if (preg_match('/^spanning-tree\s+portfast\s+bpduguard\s+default/i', $line)) {
            $this->ensureSTP();
            $this->stpConfig->bpduguardDefault = true;
            return;
        }

        // spanning-tree loopguard default
        if (preg_match('/^spanning-tree\s+loopguard\s+default/i', $line)) {
            $this->ensureSTP();
            $this->stpConfig->loopguardDefault = true;
            return;
        }

        // spanning-tree vlan <id> priority <prio>
        if (preg_match('/^spanning-tree\s+vlan\s+([\d,\-]+)\s+priority\s+(\d+)/i', $line, $m)) {
            $this->ensureSTP();
            foreach ($this->expandVlanList($m[1]) as $vid) {
                $this->stpConfig->vlanPriorities[$vid] = (int) $m[2];
            }
            return;
        }

        // spanning-tree mst configuration
        if (preg_match('/^spanning-tree\s+mst\s+configuration/i', $line)) {
            $this->ensureSTP();
            $this->stpConfig->mode = 'mstp';
            $this->state = self::STATE_MST;
            return;
        }

        // spanning-tree mst <id> priority <prio>
        if (preg_match('/^spanning-tree\s+mst\s+(\d+)\s+priority\s+(\d+)/i', $line, $m)) {
            $this->ensureSTP();
            $instanceId = (int) $m[1];
            $priority   = (int) $m[2];
            $instance   = $this->getOrCreateMSTInstance($instanceId);
            $instance->priority = $priority;
            return;
        }

        // ip route <prefix> <mask> <nexthop>
        if (preg_match('/^ip\s+route(?:\s+vrf\s+(\S+))?\s+(\S+)\s+(\S+)\s+(\S+)(?:\s+(\d+))?/i', $line, $m)) {
            $vrf     = $m[1] !== '' ? $m[1] : null;
            $prefix  = $m[2];
            $mask    = $m[3];
            $target  = $m[4];
            $metric  = isset($m[5]) && $m[5] !== '' ? (int) $m[5] : null;

            $isIpNexthop  = filter_var($target, FILTER_VALIDATE_IP) !== false;
            $isDefault    = $prefix === '0.0.0.0' && $mask === '0.0.0.0';

            $this->device->routes[] = new Route(
                type:          $isDefault ? 'default' : 'static',
                prefix:        $prefix,
                mask:          $mask,
                nextHop:       $isIpNexthop ? $target : null,
                exitInterface: ! $isIpNexthop ? $this->normalizeInterfaceName($target) : null,
                metric:        $metric,
                vrf:           $vrf,
            );
            return;
        }

        // router ospf <pid>
        if (preg_match('/^router\s+ospf\s+(\d+)/i', $line, $m)) {
            $this->device->ospfProcessId = $m[1];
            $this->state = self::STATE_OSPF;
            return;
        }

        // router bgp <asn>
        if (preg_match('/^router\s+bgp\s+(\d+)/i', $line, $m)) {
            $this->device->bgpAsn = (int) $m[1];
            $this->state = self::STATE_BGP;
            return;
        }

        // snmp-server community <name> <RO|RW>
        if (preg_match('/^snmp-server\s+community\s+(\S+)\s+(RO|RW)/i', $line, $m)) {
            $this->snmpCommunities[] = [
                'name'   => $m[1],
                'access' => strtoupper($m[2]),
            ];
            return;
        }

        // snmp-server host <ip> [version 2c] <community>
        if (preg_match('/^snmp-server\s+host\s+(\S+)(?:\s+version\s+\S+)?\s+(\S+)/i', $line, $m)) {
            $this->snmpTrapReceivers[] = [
                'ip'        => $m[1],
                'community' => $m[2],
            ];
            return;
        }

        // snmp-server contact / location
        if (preg_match('/^snmp-server\s+contact\s+(.+)/i', $line, $m)) {
            $this->snmpContact = trim($m[1]);
            return;
        }
        if (preg_match('/^snmp-server\s+location\s+(.+)/i', $line, $m)) {
            $this->snmpLocation = trim($m[1]);
            return;
        }

        // ntp server <ip>
        if (preg_match('/^ntp\s+server\s+(\S+)/i', $line, $m)) {
            $this->ntpServers[] = $m[1];
            return;
        }

        // logging host <ip>
        if (preg_match('/^logging\s+(?:host\s+)?(\d+\.\d+\.\d+\.\d+)/i', $line, $m)) {
            $this->syslogHosts[] = $m[1];
            return;
        }

        // logging trap <level>
        if (preg_match('/^logging\s+trap\s+(\S+)/i', $line, $m)) {
            $this->syslogLevel = strtolower($m[1]);
            return;
        }

        // aaa new-model
        if (preg_match('/^aaa\s+new-model/i', $line)) {
            $this->aaaEnabled = true;
            return;
        }

        // aaa authentication login default ...
        if (preg_match('/^aaa\s+authentication\s+login\s+default\s+(.+)/i', $line, $m)) {
            $this->authOrder = trim($m[1]);
            return;
        }

        // radius-server host <ip> [auth-port <p>] [acct-port <p>] [key <k>]  (IOS legacy)
        if (preg_match('/^radius-server\s+host\s+(\S+)/i', $line, $m)) {
            $server = ['ip' => $m[1], 'port' => 1812];
            if (preg_match('/auth-port\s+(\d+)/', $line, $pm)) $server['port'] = (int) $pm[1];
            if (preg_match('/key\s+(\S+)/',       $line, $pm)) $server['key']  = $pm[1];
            $this->radiusServers[] = $server;
            return;
        }

        // radius server <NAME>  (IOS-XE nuevo estilo)
        if (preg_match('/^radius\s+server\s+(\S+)/i', $line, $m)) {
            $this->currentRadiusName = $m[1];
            $this->currentRadiusData = ['name' => $m[1]];
            $this->state = self::STATE_RADIUS;
            return;
        }

        // tacacs-server host <ip> (legacy)
        if (preg_match('/^tacacs-server\s+host\s+(\S+)/i', $line, $m)) {
            $server = ['ip' => $m[1], 'port' => 49];
            if (preg_match('/key\s+(\S+)/', $line, $pm)) $server['key'] = $pm[1];
            $this->tacacsServers[] = $server;
            return;
        }

        // tacacs server <NAME>  (IOS-XE)
        if (preg_match('/^tacacs\s+server\s+(\S+)/i', $line, $m)) {
            $this->currentTacacsName = $m[1];
            $this->currentTacacsData = ['name' => $m[1]];
            $this->state = self::STATE_TACACS;
            return;
        }

        // ip ssh version 2
        if (preg_match('/^ip\s+ssh\s+version\s+(\d)/i', $line, $m)) {
            $this->sshVersion = (int) $m[1];
            return;
        }

        // ip ssh time-out <seconds>
        if (preg_match('/^ip\s+ssh\s+time-out\s+(\d+)/i', $line, $m)) {
            $this->sshTimeout = (int) $m[1];
            return;
        }

        // username <name> privilege <n> [secret|password] <pass>
        if (preg_match('/^username\s+(\S+)\s+(?:privilege\s+(\d+)\s+)?(?:secret|password)\s+\S+/i', $line, $m)) {
            $this->localUsers[$m[1]] = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 1;
            return;
        }

        // username <name> privilege <n>  (sin contraseña)
        if (preg_match('/^username\s+(\S+)\s+privilege\s+(\d+)/i', $line, $m)) {
            $this->localUsers[$m[1]] ??= (int) $m[2];
            return;
        }

        // line vty 0 15
        if (preg_match('/^line\s+vty\s+(\d+)\s+(\d+)/i', $line, $m)) {
            $this->vtyConfig = ['from' => (int) $m[1], 'to' => (int) $m[2]];
            $this->state = self::STATE_LINE;
            return;
        }

        // ── ACL ──────────────────────────────────────────────────────

        // ip access-list (standard|extended) <name>
        if (preg_match('/^ip\s+access-list\s+(standard|extended)\s+(\S+)/i', $line, $m)) {
            $this->currentACL  = new ACL(name: $m[2], type: strtolower($m[1]));
            $this->aclSequence = 10;
            $this->state       = self::STATE_ACL;
            return;
        }

        // access-list <number> (permit|deny) ... — ACL numbered (inline, sin bloque)
        if (preg_match('/^access-list\s+(\d+)\s+(permit|deny|remark)\s*(.*)/i', $line, $m)) {
            $num    = (int) $m[1];
            $action = strtolower($m[2]);
            $rest   = trim($m[3]);
            $type   = $num <= 99 || ($num >= 1300 && $num <= 1999) ? 'standard' : 'extended';
            $name   = (string) $num;

            // Buscar o crear ACL numbered
            $acl = $this->findOrCreateACL($name, $type);

            if ($action === 'remark') {
                $entry = new ACLEntry(
                    sequence: $this->aclSequence,
                    action:   'remark',
                    remark:   $rest,
                );
            } else {
                $entry = $this->parseACLInlineEntry($this->aclSequence, $action, $rest, $type);
            }
            $acl->entries[]    = $entry;
            $this->aclSequence += 10;
            return;
        }

        // ── VRF ──────────────────────────────────────────────────────

        // vrf definition <name>  (IOS-XE)
        if (preg_match('/^vrf\s+definition\s+(\S+)/i', $line, $m)) {
            $this->currentVRF = new VRFConfig(name: $m[1]);
            $this->state      = self::STATE_VRF;
            return;
        }

        // ip vrf <name>  (IOS legacy)
        if (preg_match('/^ip\s+vrf\s+(\S+)/i', $line, $m)) {
            $this->currentVRF = new VRFConfig(name: $m[1]);
            $this->state      = self::STATE_VRF;
            return;
        }

        // ── QoS ──────────────────────────────────────────────────────

        // class-map (match-any|match-all) <name>
        if (preg_match('/^class-map\s+(?:(match-any|match-all)\s+)?(\S+)/i', $line, $m)) {
            $matchType            = isset($m[1]) && $m[1] !== '' ? strtolower($m[1]) : 'match-any';
            $this->currentClassMap= new QoSClassMap(name: $m[2], matchType: $matchType);
            $this->state          = self::STATE_CLASSMAP;
            return;
        }

        // policy-map <name>
        if (preg_match('/^policy-map\s+(\S+)/i', $line, $m)) {
            $this->currentPolicyMap   = new QoSPolicy(name: $m[1]);
            $this->currentPolicyClass = null;
            $this->state              = self::STATE_POLICYMAP;
            return;
        }
    }

    // ─── Procesamiento de líneas de bloque ────────────────────────

    private function processBlockLine(string $line): void
    {
        match ($this->state) {
            self::STATE_VLAN         => $this->parseVlanLine($line),
            self::STATE_INTERFACE    => $this->parseInterfaceLine($line),
            self::STATE_OSPF         => $this->parseOSPFLine($line),
            self::STATE_BGP          => $this->parseBGPLine($line),
            self::STATE_MST          => $this->parseMSTLine($line),
            self::STATE_LINE         => $this->parseLineLine($line),
            self::STATE_RADIUS       => $this->parseRadiusLine($line),
            self::STATE_TACACS       => $this->parseTacacsLine($line),
            self::STATE_ACL          => $this->parseACLLine($line),
            self::STATE_VRF          => $this->parseVRFLine($line),
            self::STATE_VRF_AF       => $this->parseVRFAddressFamilyLine($line),
            self::STATE_CLASSMAP     => $this->parseClassMapLine($line),
            self::STATE_POLICYMAP    => $this->parsePolicyMapLine($line),
            self::STATE_POLICY_CLASS => $this->parsePolicyClassLine($line),
            default                  => null,
        };
    }

    // ─── Parsers de bloque ────────────────────────────────────────

    private function parseVlanLine(string $line): void
    {
        if (preg_match('/^name\s+(.+)/i', $line, $m)) {
            if ($this->currentVlan) {
                $this->currentVlan->name = trim($m[1]);
            }
        }
    }

    private function parseInterfaceLine(string $line): void
    {
        $iface = $this->currentIface;
        if (! $iface) return;

        // description
        if (preg_match('/^description\s+(.+)/i', $line, $m)) {
            $iface->description = trim($m[1]);
            return;
        }

        // shutdown
        if (trim($line) === 'shutdown') {
            $iface->shutdown = true;
            return;
        }
        if (trim($line) === 'no shutdown') {
            $iface->shutdown = false;
            return;
        }

        // switchport mode access
        if (preg_match('/^switchport\s+mode\s+access/i', $line)) {
            $iface->mode = 'access';
            return;
        }

        // switchport mode trunk
        if (preg_match('/^switchport\s+mode\s+trunk/i', $line)) {
            $iface->mode = 'trunk';
            return;
        }

        // no switchport (routed port)
        if (preg_match('/^no\s+switchport/i', $line)) {
            $iface->mode = 'routed';
            return;
        }

        // switchport access vlan <id>
        if (preg_match('/^switchport\s+access\s+vlan\s+(\d+)/i', $line, $m)) {
            $iface->accessVlan = (int) $m[1];
            if ($iface->mode === 'unknown') $iface->mode = 'access';
            return;
        }

        // switchport trunk allowed vlan [add] <list>
        if (preg_match('/^switchport\s+trunk\s+allowed\s+vlan\s+(add\s+)?(.+)/i', $line, $m)) {
            $vlans = $this->expandVlanList(trim($m[2]));
            $iface->trunkAllowedVlans = array_unique(
                array_merge($iface->trunkAllowedVlans, $vlans)
            );
            if ($iface->mode === 'unknown') $iface->mode = 'trunk';
            return;
        }

        // switchport trunk native vlan <id>
        if (preg_match('/^switchport\s+trunk\s+native\s+vlan\s+(\d+)/i', $line, $m)) {
            $iface->nativeVlan = (int) $m[1];
            return;
        }

        // channel-group <id> mode <mode>
        if (preg_match('/^channel-group\s+(\d+)\s+mode\s+(\S+)/i', $line, $m)) {
            $iface->lagGroupId = (int) $m[1];
            $iface->lagMode    = strtolower($m[2]); // active|passive|on|desirable|auto
            $iface->mode       = 'lag-member';
            return;
        }

        // ip address <ip> <mask>
        if (preg_match('/^ip\s+address\s+(\S+)\s+(\S+)/i', $line, $m)) {
            $ip     = $m[1];
            $prefix = $this->maskToPrefix($m[2]);
            $iface->ipAddresses[] = ['ip' => $ip, 'prefix' => $prefix];
            if ($iface->mode === 'unknown') {
                $iface->mode = $iface->isSVI() ? 'svi' : 'routed';
            }
            return;
        }

        // ip helper-address <ip>
        if (preg_match('/^ip\s+helper-address\s+(\S+)/i', $line, $m)) {
            $iface->helperAddresses[] = $m[1];
            return;
        }

        // standby <group> ip <vip>  (HSRP)
        if (preg_match('/^standby\s+(\d+)\s+ip\s+(\S+)/i', $line, $m)) {
            $group = $this->getOrCreateHSRPGroup($iface, (int) $m[1], 'hsrp');
            $group->virtualIp = $m[2];
            return;
        }

        // standby <group> priority <prio>
        if (preg_match('/^standby\s+(\d+)\s+priority\s+(\d+)/i', $line, $m)) {
            $group = $this->getOrCreateHSRPGroup($iface, (int) $m[1], 'hsrp');
            $group->priority = (int) $m[2];
            return;
        }

        // standby <group> preempt
        if (preg_match('/^standby\s+(\d+)\s+preempt/i', $line, $m)) {
            $group = $this->getOrCreateHSRPGroup($iface, (int) $m[1], 'hsrp');
            $group->preempt = true;
            return;
        }

        // standby <group> timers <hello> <hold>
        if (preg_match('/^standby\s+(\d+)\s+timers\s+(\d+)\s+(\d+)/i', $line, $m)) {
            $group = $this->getOrCreateHSRPGroup($iface, (int) $m[1], 'hsrp');
            $group->helloTimer = (int) $m[2];
            $group->holdTimer  = (int) $m[3];
            return;
        }

        // vrrp <group> ip <vip>
        if (preg_match('/^vrrp\s+(\d+)\s+ip\s+(\S+)/i', $line, $m)) {
            $group = $this->getOrCreateHSRPGroup($iface, (int) $m[1], 'vrrp');
            $group->virtualIp = $m[2];
            return;
        }

        // vrrp <group> priority <prio>
        if (preg_match('/^vrrp\s+(\d+)\s+priority\s+(\d+)/i', $line, $m)) {
            $group = $this->getOrCreateHSRPGroup($iface, (int) $m[1], 'vrrp');
            $group->priority = (int) $m[2];
            return;
        }

        // spanning-tree portfast
        if (preg_match('/^spanning-tree\s+portfast/i', $line)) {
            $iface->stpPortfast = true;
            return;
        }

        // spanning-tree bpduguard enable
        if (preg_match('/^spanning-tree\s+bpduguard\s+enable/i', $line)) {
            $iface->stpBpduguard = true;
            return;
        }

        // spanning-tree cost <cost>
        if (preg_match('/^spanning-tree\s+(?:vlan\s+\S+\s+)?cost\s+(\d+)/i', $line, $m)) {
            $iface->stpCost = (int) $m[1];
            return;
        }

        // spanning-tree port-priority <prio>
        if (preg_match('/^spanning-tree\s+port-priority\s+(\d+)/i', $line, $m)) {
            $iface->stpPriority = (int) $m[1];
            return;
        }

        // switchport port-security maximum <n>
        if (preg_match('/^switchport\s+port-security\s+maximum\s+(\d+)/i', $line, $m)) {
            $iface->macLimit = (int) $m[1];
            return;
        }

        // ip vrf forwarding <name>  /  vrf forwarding <name> (IOS-XE)
        if (preg_match('/^(?:ip\s+)?vrf\s+forwarding\s+(\S+)/i', $line, $m)) {
            $iface->vrf = $m[1];
            return;
        }

        // service-policy input <policy>
        if (preg_match('/^service-policy\s+input\s+(\S+)/i', $line, $m)) {
            $iface->ingressPolicy = $m[1];
            return;
        }

        // service-policy output <policy>
        if (preg_match('/^service-policy\s+output\s+(\S+)/i', $line, $m)) {
            $iface->egressPolicy = $m[1];
            return;
        }

        // ip access-group <name> in
        if (preg_match('/^ip\s+access-group\s+(\S+)\s+in\b/i', $line, $m)) {
            $iface->ingressAcl = $m[1];
            return;
        }

        // ip access-group <name> out
        if (preg_match('/^ip\s+access-group\s+(\S+)\s+out\b/i', $line, $m)) {
            $iface->egressAcl = $m[1];
            return;
        }

        // ip dhcp snooping limit rate (no map directo, ignorar)
    }

    private function parseOSPFLine(string $line): void
    {
        // router-id <id>
        if (preg_match('/^router-id\s+(\S+)/i', $line, $m)) {
            $this->device->ospfRouterId = $m[1];
            return;
        }

        // network <ip> <wildcard> area <area>  → agregar ruta OSPF
        if (preg_match('/^network\s+(\S+)\s+(\S+)\s+area\s+(\S+)/i', $line, $m)) {
            $mask = $this->wildcardToMask($m[2]);
            $this->device->routes[] = new Route(
                type:   'ospf',
                prefix: $m[1],
                mask:   $mask,
                tag:    "area:{$m[3]}",
            );
            return;
        }
    }

    private function parseBGPLine(string $line): void
    {
        // neighbor <ip> remote-as <asn>
        if (preg_match('/^neighbor\s+(\S+)\s+remote-as\s+(\d+)/i', $line, $m)) {
            $this->device->routes[] = new Route(
                type:    'bgp',
                prefix:  'bgp-neighbor',
                mask:    '0.0.0.0',
                nextHop: $m[1],
                tag:     "remote-as:{$m[2]}",
            );
        }
    }

    private function parseMSTLine(string $line): void
    {
        // name <region>
        if (preg_match('/^name\s+(.+)/i', $line, $m)) {
            $this->stpConfig->mstRegion = trim($m[1]);
            return;
        }

        // revision <n>
        if (preg_match('/^revision\s+(\d+)/i', $line, $m)) {
            $this->stpConfig->mstRevision = (int) $m[1];
            return;
        }

        // instance <id> vlan <range>
        if (preg_match('/^instance\s+(\d+)\s+vlan\s+(.+)/i', $line, $m)) {
            $instance        = $this->getOrCreateMSTInstance((int) $m[1]);
            $instance->vlans = array_merge(
                $instance->vlans,
                $this->expandVlanList(trim($m[2]))
            );
            return;
        }
    }

    private function parseLineLine(string $line): void
    {
        // transport input ssh
        if (preg_match('/^transport\s+input\s+(.+)/i', $line, $m)) {
            $this->vtyConfig['transport'] = trim($m[1]);
            return;
        }

        // exec-timeout <min> <sec>
        if (preg_match('/^exec-timeout\s+(\d+)/i', $line, $m)) {
            $this->vtyConfig['exec_timeout_min'] = (int) $m[1];
            return;
        }

        // login local / login
        if (preg_match('/^login(\s+local)?/i', $line, $m)) {
            $this->vtyConfig['login'] = isset($m[1]) && trim($m[1]) === 'local' ? 'local' : 'line';
            return;
        }
    }

    private function parseRadiusLine(string $line): void
    {
        // address ipv4 <ip> auth-port <port> acct-port <port>
        if (preg_match('/^address\s+ipv4\s+(\S+)/i', $line, $m)) {
            $this->currentRadiusData['ip'] = $m[1];
            if (preg_match('/auth-port\s+(\d+)/', $line, $pm)) {
                $this->currentRadiusData['port'] = (int) $pm[1];
            }
        }

        // key <secret>
        if (preg_match('/^key\s+\d*\s*(\S+)/i', $line, $m)) {
            $this->currentRadiusData['key'] = $m[1];
        }
    }

    private function parseTacacsLine(string $line): void
    {
        if (preg_match('/^address\s+ipv4\s+(\S+)/i', $line, $m)) {
            $this->currentTacacsData['ip'] = $m[1];
            if (preg_match('/port\s+(\d+)/', $line, $pm)) {
                $this->currentTacacsData['port'] = (int) $pm[1];
            }
        }
        if (preg_match('/^key\s+\d*\s*(\S+)/i', $line, $m)) {
            $this->currentTacacsData['key'] = $m[1];
        }
    }

    // ─── Parsers de bloque: ACL / VRF / QoS ──────────────────────

    private function parseACLLine(string $line): void
    {
        if (! $this->currentACL) return;

        // remark
        if (preg_match('/^remark\s+(.*)/i', $line, $m)) {
            $this->currentACL->entries[] = new ACLEntry(
                sequence: $this->aclSequence,
                action:   'remark',
                remark:   trim($m[1]),
            );
            $this->aclSequence += 10;
            return;
        }

        // [sequence] (permit|deny) <rest>
        if (preg_match('/^(\d+)\s+(permit|deny)\s+(.*)/i', $line, $m)) {
            $seq    = (int) $m[1];
            $action = strtolower($m[2]);
            $rest   = trim($m[3]);
            $entry  = $this->parseACLInlineEntry($seq, $action, $rest, $this->currentACL->type);
            $this->currentACL->entries[] = $entry;
            $this->aclSequence = $seq + 10;
            return;
        }

        // (permit|deny) <rest>  (sin número de secuencia explícito)
        if (preg_match('/^(permit|deny)\s+(.*)/i', $line, $m)) {
            $action = strtolower($m[1]);
            $rest   = trim($m[2]);
            $entry  = $this->parseACLInlineEntry($this->aclSequence, $action, $rest, $this->currentACL->type);
            $this->currentACL->entries[] = $entry;
            $this->aclSequence += 10;
        }
    }

    private function parseACLInlineEntry(int $seq, string $action, string $rest, string $type): ACLEntry
    {
        $protocol      = 'ip';
        $source        = 'any';
        $sourceWild    = null;
        $sourcePort    = null;
        $destination   = 'any';
        $destWild      = null;
        $destPort      = null;
        $icmpType      = null;
        $log           = false;
        $established   = false;

        $tokens = preg_split('/\s+/', $rest);
        $i      = 0;

        // Protocolo (solo en extended)
        if ($type === 'extended' || $type === 'named') {
            $proto = strtolower($tokens[$i] ?? 'ip');
            if (in_array($proto, ['ip', 'tcp', 'udp', 'icmp', 'ospf', 'eigrp', 'gre', 'esp', 'ahp'], true)) {
                $protocol = $proto;
                $i++;
            }
        }

        // Source
        if (isset($tokens[$i])) {
            if ($tokens[$i] === 'any') {
                $source = 'any';
                $i++;
            } elseif ($tokens[$i] === 'host') {
                $source = $tokens[$i + 1] ?? 'any';
                $i += 2;
            } else {
                $source     = $tokens[$i] ?? 'any';
                $sourceWild = $tokens[$i + 1] ?? null;
                $i         += 2;
                // Si el siguiente token no es máscara wildcard, retroceder
                if ($sourceWild !== null && ! preg_match('/^\d+\.\d+\.\d+\.\d+$/', $sourceWild)) {
                    $sourceWild = null;
                    $i--;
                }
            }
        }

        // Source port (tcp/udp)
        if (in_array($protocol, ['tcp', 'udp'], true) && isset($tokens[$i])) {
            if (in_array($tokens[$i], ['eq', 'gt', 'lt', 'range', 'neq'], true)) {
                $op = $tokens[$i++];
                $p1 = $tokens[$i++] ?? '';
                $sourcePort = $op === 'range' ? "$op $p1 " . ($tokens[$i++] ?? '') : "$op $p1";
            }
        }

        // Destination
        if ($type === 'extended' || $type === 'named') {
            if (isset($tokens[$i])) {
                if ($tokens[$i] === 'any') {
                    $destination = 'any';
                    $i++;
                } elseif ($tokens[$i] === 'host') {
                    $destination = $tokens[$i + 1] ?? 'any';
                    $i += 2;
                } else {
                    $destination = $tokens[$i] ?? 'any';
                    $destWild    = $tokens[$i + 1] ?? null;
                    $i          += 2;
                    if ($destWild !== null && ! preg_match('/^\d+\.\d+\.\d+\.\d+$/', $destWild)) {
                        $destWild = null;
                        $i--;
                    }
                }
            }

            // Destination port
            if (in_array($protocol, ['tcp', 'udp'], true) && isset($tokens[$i])) {
                if (in_array($tokens[$i], ['eq', 'gt', 'lt', 'range', 'neq'], true)) {
                    $op = $tokens[$i++];
                    $p1 = $tokens[$i++] ?? '';
                    $destPort = $op === 'range' ? "$op $p1 " . ($tokens[$i++] ?? '') : "$op $p1";
                }
            }

            // ICMP type
            if ($protocol === 'icmp' && isset($tokens[$i]) && ! in_array($tokens[$i], ['log', 'established'], true)) {
                $icmpType = $tokens[$i++];
            }
        }

        // Flags finales
        while (isset($tokens[$i])) {
            if ($tokens[$i] === 'log')         $log = true;
            if ($tokens[$i] === 'established') $established = true;
            $i++;
        }

        return new ACLEntry(
            sequence:            $seq,
            action:              $action,
            protocol:            $protocol,
            source:              $source,
            sourceWildcard:      $sourceWild,
            sourcePort:          $sourcePort,
            destination:         $destination,
            destinationWildcard: $destWild,
            destinationPort:     $destPort,
            icmpType:            $icmpType,
            log:                 $log,
            established:         $established,
        );
    }

    private function parseVRFLine(string $line): void
    {
        if (! $this->currentVRF) return;

        // description <text>
        if (preg_match('/^description\s+(.+)/i', $line, $m)) {
            $this->currentVRF->description = trim($m[1]);
            return;
        }

        // rd <value>
        if (preg_match('/^rd\s+(\S+)/i', $line, $m)) {
            $this->currentVRF->rd = $m[1];
            return;
        }

        // address-family ipv4/ipv6
        if (preg_match('/^address-family\s+(ipv4|ipv6)/i', $line, $m)) {
            if (strtolower($m[1]) === 'ipv6') $this->currentVRF->ipv6 = true;
            $this->state = self::STATE_VRF_AF;
            return;
        }
    }

    private function parseVRFAddressFamilyLine(string $line): void
    {
        if (! $this->currentVRF) return;

        // exit-address-family → volver a bloque VRF
        if (preg_match('/^exit-address-family/i', $line)) {
            $this->state = self::STATE_VRF;
            return;
        }

        // route-target (import|export) <value>
        if (preg_match('/^route-target\s+(import|export)\s+(\S+)/i', $line, $m)) {
            if (strtolower($m[1]) === 'import') {
                $this->currentVRF->routeTargetImport[] = $m[2];
            } else {
                $this->currentVRF->routeTargetExport[] = $m[2];
            }
        }
    }

    private function parseClassMapLine(string $line): void
    {
        if (! $this->currentClassMap) return;

        // description
        if (preg_match('/^description\s+(.+)/i', $line, $m)) {
            return; // ignorar descripción del class-map
        }

        // match <criteria>
        if (preg_match('/^match\s+(.+)/i', $line, $m)) {
            $this->currentClassMap->matchStatements[] = trim($m[1]);
        }
    }

    private function parsePolicyMapLine(string $line): void
    {
        if (! $this->currentPolicyMap) return;

        // description
        if (preg_match('/^description\s+(.+)/i', $line, $m)) {
            $this->currentPolicyMap->description = trim($m[1]);
            return;
        }

        // class <name>  → inicio de sub-bloque (usando doble-indentado en IOS)
        // En IOS, `class` dentro de `policy-map` está al primer nivel de indentación
        // pero nosotros lo recibimos ya sin la primera indentación → es no-indentado aquí
        if (preg_match('/^class\s+(\S+)/i', $line, $m)) {
            // Finalizar la clase anterior si existía
            if ($this->currentPolicyClass !== null) {
                $this->currentPolicyMap->classes[] = $this->currentPolicyClass;
            }
            $this->currentPolicyClass = new QoSPolicyClass(classMapName: $m[1]);
            $this->state = self::STATE_POLICY_CLASS;
        }
    }

    private function parsePolicyClassLine(string $line): void
    {
        if (! $this->currentPolicyClass) return;

        // Si llega otra clase (mismo nivel de indentación), volver a parsePolicyMapLine
        if (preg_match('/^class\s+(\S+)/i', $line, $m)) {
            $this->currentPolicyMap->classes[] = $this->currentPolicyClass;
            $this->currentPolicyClass = new QoSPolicyClass(classMapName: $m[1]);
            return;
        }

        // bandwidth <kbps>
        if (preg_match('/^bandwidth\s+(\d+)$/i', $line, $m)) {
            $this->currentPolicyClass->bandwidthKbps = (int) $m[1];
            return;
        }

        // bandwidth percent <n>
        if (preg_match('/^bandwidth\s+percent\s+(\d+)/i', $line, $m)) {
            $this->currentPolicyClass->bandwidthPercent = (int) $m[1];
            return;
        }

        // priority <kbps>
        if (preg_match('/^priority\s+(\d+)$/i', $line, $m)) {
            $this->currentPolicyClass->priorityKbps = (int) $m[1];
            return;
        }

        // priority percent <n>
        if (preg_match('/^priority\s+percent\s+(\d+)/i', $line, $m)) {
            $this->currentPolicyClass->priorityPercent = (int) $m[1];
            return;
        }

        // police rate <bps> [burst <bytes>]  (IOS-XE)
        if (preg_match('/^police\s+rate\s+(\d+)(?:\s+bps)?/i', $line, $m)) {
            $this->currentPolicyClass->policeRateBps = (int) $m[1];
            if (preg_match('/burst\s+(\d+)/', $line, $bm)) {
                $this->currentPolicyClass->policeBurstBytes = (int) $bm[1];
            }
            return;
        }

        // police <bps> [<burst>] [exceed-action <action>]  (IOS legacy)
        if (preg_match('/^police\s+(\d+)(?:\s+(\d+))?/i', $line, $m)) {
            $this->currentPolicyClass->policeRateBps = (int) $m[1];
            if (isset($m[2]) && $m[2] !== '') {
                $this->currentPolicyClass->policeBurstBytes = (int) $m[2];
            }
            if (preg_match('/exceed-action\s+(\S+)/', $line, $em)) {
                $this->currentPolicyClass->policeExceedAction = $em[1];
            }
            return;
        }

        // set dscp <value>
        if (preg_match('/^set\s+dscp\s+(\S+)/i', $line, $m)) {
            $this->currentPolicyClass->setDscp = $m[1];
            return;
        }

        // set cos <value>
        if (preg_match('/^set\s+cos\s+(\d+)/i', $line, $m)) {
            $this->currentPolicyClass->setCos = $m[1];
            return;
        }

        // set precedence <value>
        if (preg_match('/^set\s+ip\s+precedence\s+(\S+)/i', $line, $m)) {
            $this->currentPolicyClass->setPrecedence = $m[1];
            return;
        }

        // queue-limit <n> packets
        if (preg_match('/^queue-limit\s+(.+)/i', $line, $m)) {
            $this->currentPolicyClass->queueLimit = trim($m[1]);
            return;
        }

        // fair-queue
        if (preg_match('/^fair-queue/i', $line)) {
            $this->currentPolicyClass->fairQueue = true;
            return;
        }

        // shape average <bps>
        if (preg_match('/^shape\s+average/i', $line)) {
            $this->currentPolicyClass->shapeAverage = true;
        }
    }

    // ─── Finalización de bloque ───────────────────────────────────

    private function finalizeCurrentBlock(): void
    {
        match ($this->state) {
            self::STATE_VLAN         => $this->finalizeVlan(),
            self::STATE_INTERFACE    => $this->finalizeInterface(),
            self::STATE_RADIUS       => $this->finalizeRadius(),
            self::STATE_TACACS       => $this->finalizeTacacs(),
            self::STATE_ACL          => $this->finalizeACL(),
            self::STATE_VRF,
            self::STATE_VRF_AF       => $this->finalizeVRF(),
            self::STATE_CLASSMAP     => $this->finalizeClassMap(),
            self::STATE_POLICYMAP,
            self::STATE_POLICY_CLASS => $this->finalizePolicyMap(),
            default                  => null,
        };
    }

    private function finalizeVlan(): void
    {
        if ($this->currentVlan) {
            // Evitar duplicados
            foreach ($this->device->vlans as $existing) {
                if ($existing->id === $this->currentVlan->id) {
                    $this->currentVlan = null;
                    return;
                }
            }
            // Filtrar VLAN 1 (default, no se crea explícitamente en EXOS)
            if ($this->currentVlan->id !== 1) {
                $this->device->vlans[] = $this->currentVlan;
            }
            $this->currentVlan = null;
        }
    }

    private function finalizeInterface(): void
    {
        if ($this->currentIface) {
            // Inferir modo SVI si el nombre empieza con "Vlan"
            if ($this->currentIface->mode === 'unknown' && $this->currentIface->isSVI()) {
                $this->currentIface->mode = 'svi';
            }
            // Inferir modo LAG master si es Port-channel y no es miembro
            if ($this->currentIface->isLAGMaster() && $this->currentIface->mode === 'unknown') {
                $this->currentIface->mode = 'lag';
            }

            $this->device->interfaces[] = $this->currentIface;
            $this->currentIface = null;
        }
    }

    private function finalizeRadius(): void
    {
        if ($this->currentRadiusData && isset($this->currentRadiusData['ip'])) {
            $this->radiusServers[] = $this->currentRadiusData;
        }
        $this->currentRadiusName = null;
        $this->currentRadiusData = [];
    }

    private function finalizeTacacs(): void
    {
        if ($this->currentTacacsData && isset($this->currentTacacsData['ip'])) {
            $this->tacacsServers[] = $this->currentTacacsData;
        }
        $this->currentTacacsName = null;
        $this->currentTacacsData = [];
    }

    private function finalizeACL(): void
    {
        if ($this->currentACL) {
            $this->device->acls[] = $this->currentACL;
            $this->currentACL  = null;
            $this->aclSequence = 10;
        }
    }

    private function finalizeVRF(): void
    {
        if ($this->currentVRF) {
            $this->device->vrfs[] = $this->currentVRF;
            $this->currentVRF  = null;
        }
    }

    private function finalizeClassMap(): void
    {
        if ($this->currentClassMap) {
            $this->device->classMaps[] = $this->currentClassMap;
            $this->currentClassMap  = null;
        }
    }

    private function finalizePolicyMap(): void
    {
        if ($this->currentPolicyMap) {
            // Guardar la última clase si quedó pendiente
            if ($this->currentPolicyClass !== null) {
                $this->currentPolicyMap->classes[] = $this->currentPolicyClass;
                $this->currentPolicyClass = null;
            }
            $this->device->qosPolicies[] = $this->currentPolicyMap;
            $this->currentPolicyMap = null;
        }
    }

    // ─── Post-procesamiento ───────────────────────────────────────

    /**
     * Construye los LAGGroups consolidando Port-channel y channel-group info.
     */
    private function buildLAGGroups(): void
    {
        $lagMap = []; // id → LAGGroup

        // Primero, recoger Port-channel interfaces (master)
        foreach ($this->device->interfaces as $iface) {
            if ($iface->isLAGMaster()) {
                if (preg_match('/Port-channel(\d+)/i', $iface->name, $m)) {
                    $id = (int) $m[1];
                    $lagMap[$id] = new LAGGroup(
                        id:          $id,
                        mode:        'lacp-active', // default, se ajusta con miembros
                        description: $iface->description,
                    );
                }
            }
        }

        // Luego, asignar miembros a los grupos
        foreach ($this->device->interfaces as $iface) {
            if ($iface->lagGroupId !== null) {
                $id = $iface->lagGroupId;

                if (! isset($lagMap[$id])) {
                    $lagMap[$id] = new LAGGroup(id: $id);
                }

                // Determinar modo LACP según channel-group mode
                $lagMap[$id]->mode = match ($iface->lagMode) {
                    'active'   => 'lacp-active',
                    'passive'  => 'lacp-passive',
                    'on'       => 'static',
                    default    => 'lacp-active',
                };

                $lagMap[$id]->members[] = $iface->name;
            }
        }

        $this->device->lagGroups = array_values($lagMap);
    }

    /**
     * Construye los ServiceConfig consolidando SNMP, NTP, Syslog, AAA, SSH.
     */
    private function buildServices(): void
    {
        if (! empty($this->snmpCommunities) || ! empty($this->snmpTrapReceivers)) {
            $this->device->services[] = ServiceConfig::snmp(
                communities:   $this->snmpCommunities,
                trapReceivers: $this->snmpTrapReceivers,
                contact:       $this->snmpContact,
                location:      $this->snmpLocation,
            );
        }

        if (! empty($this->ntpServers)) {
            $this->device->services[] = ServiceConfig::ntp(
                servers: array_unique($this->ntpServers),
            );
        }

        if (! empty($this->syslogHosts)) {
            $this->device->services[] = ServiceConfig::syslog(
                hosts: array_unique($this->syslogHosts),
                level: $this->syslogLevel,
            );
        }

        if (! empty($this->radiusServers)) {
            $this->device->services[] = ServiceConfig::radius(
                servers:   $this->radiusServers,
                enabled:   $this->aaaEnabled,
                authOrder: $this->authOrder,
            );
        }

        if (! empty($this->tacacsServers)) {
            $this->device->services[] = ServiceConfig::tacacs(
                servers: $this->tacacsServers,
                enabled: $this->aaaEnabled,
            );
        }

        $this->device->services[] = ServiceConfig::ssh(
            version: $this->sshVersion,
            timeout: $this->sshTimeout,
            enabled: true,
        );
    }

    /**
     * Consolida información de gestión del equipo.
     */
    private function buildManagement(): void
    {
        $this->device->management = new ManagementConfig(
            hostname:        $this->device->hostname,
            domainName:      $this->domainName,
            dnsServers:      array_unique($this->dnsServers),
            banner:          $this->banner,
            passwordEncrypt: $this->passwordEncrypt,
            localUsers:      $this->localUsers,
            vtyConfig:       $this->vtyConfig,
        );
    }

    // ─── Post-procesamiento: VRF ─────────────────────────────────

    /**
     * Relaciona interfaces con su VRF declarado.
     * Se ejecuta después de parsear todas las interfaces.
     */
    private function buildVRFInterfaceMap(): void
    {
        foreach ($this->device->interfaces as $iface) {
            if ($iface->vrf === null) continue;

            foreach ($this->device->vrfs as $vrf) {
                if ($vrf->name === $iface->vrf) {
                    $vrf->interfaces[] = $iface->name;
                    break;
                }
            }
        }
    }

    // ─── Utilidades internas ──────────────────────────────────────

    private function ensureSTP(): void
    {
        $this->stpConfig ??= new STPConfig();
    }

    /**
     * Busca o crea una ACL numbered en $device->acls.
     * Usada para ACLs numbered que no tienen bloque, solo líneas globales.
     */
    private function findOrCreateACL(string $name, string $type): ACL
    {
        foreach ($this->device->acls as $acl) {
            if ($acl->name === $name) return $acl;
        }

        $acl = new ACL(name: $name, type: $type);
        $this->device->acls[] = $acl;
        return $acl;
    }

    private function detectInterfaceType(NetworkInterface $iface): void
    {
        $name = strtolower($iface->name);
        if (str_starts_with($name, 'vlan')) {
            $iface->mode = 'svi';
            // Extraer VID del nombre Vlan100
            if (preg_match('/vlan(\d+)/i', $iface->name, $m)) {
                $iface->accessVlan = (int) $m[1];
            }
        } elseif (str_starts_with($name, 'loopback')) {
            $iface->mode = 'loopback';
        } elseif (str_starts_with($name, 'port-channel')) {
            $iface->mode = 'lag';
        }
    }

    private function getOrCreateHSRPGroup(NetworkInterface $iface, int $groupId, string $protocol): HSRPGroup
    {
        foreach ($iface->hsrpGroups as $group) {
            if ($group->groupId === $groupId) {
                return $group;
            }
        }

        $group = new HSRPGroup(groupId: $groupId, virtualIp: '', protocol: $protocol);
        $iface->hsrpGroups[] = $group;

        return $group;
    }

    private function getOrCreateMSTInstance(int $id): STPInstance
    {
        $this->ensureSTP();

        foreach ($this->stpConfig->instances as $instance) {
            if ($instance->id === $id) {
                return $instance;
            }
        }

        $instance = new STPInstance(id: $id);
        $this->stpConfig->instances[] = $instance;

        return $instance;
    }
}
