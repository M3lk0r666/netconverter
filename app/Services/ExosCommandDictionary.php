<?php

namespace App\Services;

/**
 * Diccionario de comandos Extreme Networks EXOS (ExtremeXOS).
 *
 * Organizado por categoría funcional. Cada entrada tiene:
 *   - intent:   qué hace el comando (para el modelo)
 *   - command:  sintaxis exacta con placeholders en <ángulos>
 *   - notes:    advertencias, diferencias o variantes importantes
 *
 * Se inyecta en el prompt ANTES de la configuración a convertir.
 * Solo las secciones relevantes al contexto de la conversión se incluyen.
 */
class ExosCommandDictionary
{
    // -------------------------------------------------------------------------
    // Secciones del diccionario
    // -------------------------------------------------------------------------

    public static function get(): array
    {
        return [

            // -----------------------------------------------------------------
            'vlans' => [
                'title'    => 'VLANs',
                'commands' => [
                    [
                        'intent'  => 'Crear VLAN con nombre y VLAN ID (tag)',
                        'command' => 'create vlan <nombre_vlan> tag <VID>',
                        'notes'   => 'El nombre no puede tener espacios. VID entre 2 y 4094.',
                    ],
                    [
                        'intent'  => 'Renombrar una VLAN existente',
                        'command' => 'configure vlan <nombre_vlan> name "<nuevo_nombre>"',
                        'notes'   => 'El nombre va entre comillas si contiene caracteres especiales.',
                    ],
                    [
                        'intent'  => 'Asignar dirección IP a una VLAN (gestión o enrutamiento)',
                        'command' => 'configure vlan <nombre_vlan> ipaddress <ip_address>/<prefix>',
                        'notes'   => 'Usar prefijo CIDR. Ej: 192.168.10.1/24. Alternativa con máscara: configure vlan <nombre> ipaddress <ip> <mask>',
                    ],
                    [
                        'intent'  => 'Eliminar dirección IP de una VLAN',
                        'command' => 'unconfigure vlan <nombre_vlan> ipaddress',
                        'notes'   => '',
                    ],
                    [
                        'intent'  => 'Habilitar enrutamiento IP en la VLAN (L3)',
                        'command' => 'enable ipforwarding vlan <nombre_vlan>',
                        'notes'   => 'Necesario en switches de distribución o core que enrutan entre VLANs.',
                    ],
                    [
                        'intent'  => 'Agregar descripción a una VLAN',
                        'command' => 'configure vlan <nombre_vlan> description "<descripcion>"',
                        'notes'   => '',
                    ],
                ],
            ],

            // -----------------------------------------------------------------
            'ports_access' => [
                'title'    => 'Puertos de Acceso (untagged)',
                'commands' => [
                    [
                        'intent'  => 'Asignar puerto como acceso (untagged) a una VLAN',
                        'command' => 'configure vlan <nombre_vlan> add ports <puerto> untagged',
                        'notes'   => 'Un puerto solo puede ser untagged en UNA VLAN. Ej: configure vlan Usuarios add ports 1 untagged',
                    ],
                    [
                        'intent'  => 'Asignar múltiples puertos como acceso a una VLAN',
                        'command' => 'configure vlan <nombre_vlan> add ports <p1>,<p2>,<p3>-<pN> untagged',
                        'notes'   => 'Se pueden usar rangos con guión y listas con coma. Ej: ports 1,3,5-10 untagged',
                    ],
                    [
                        'intent'  => 'Eliminar puerto de una VLAN',
                        'command' => 'configure vlan <nombre_vlan> delete ports <puerto>',
                        'notes'   => '',
                    ],
                    [
                        'intent'  => 'Configurar descripción de puerto',
                        'command' => 'configure ports <puerto> display-string "<descripcion>"',
                        'notes'   => 'Equivalente a "description" en Cisco. Ej: configure ports 1 display-string "PC-Gerencia"',
                    ],
                    [
                        'intent'  => 'Deshabilitar un puerto',
                        'command' => 'disable port <puerto>',
                        'notes'   => '',
                    ],
                    [
                        'intent'  => 'Habilitar un puerto',
                        'command' => 'enable port <puerto>',
                        'notes'   => 'Por defecto los puertos están habilitados.',
                    ],
                    [
                        'intent'  => 'Configurar velocidad y duplex de un puerto',
                        'command' => 'configure ports <puerto> auto off speed <10|100|1000> duplex <half|full>',
                        'notes'   => 'Para autonegociación: configure ports <puerto> auto on',
                    ],
                ],
            ],

            // -----------------------------------------------------------------
            'ports_trunk' => [
                'title'    => 'Puertos Trunk (tagged)',
                'commands' => [
                    [
                        'intent'  => 'Agregar VLAN como tagged (trunk) en un puerto',
                        'command' => 'configure vlan <nombre_vlan> add ports <puerto> tagged',
                        'notes'   => 'Un puerto puede ser tagged en múltiples VLANs simultáneamente.',
                    ],
                    [
                        'intent'  => 'Agregar múltiples VLANs tagged a un puerto trunk',
                        'command' => "configure vlan <vlan1> add ports <puerto> tagged\nconfigure vlan <vlan2> add ports <puerto> tagged",
                        'notes'   => 'En EXOS se agrega cada VLAN individualmente. No existe un comando "trunk allowed vlan" como en Cisco.',
                    ],
                    [
                        'intent'  => 'VLAN nativa en trunk (untagged en el mismo puerto trunk)',
                        'command' => 'configure vlan <nombre_vlan_nativa> add ports <puerto> untagged',
                        'notes'   => 'En EXOS la VLAN nativa se configura como untagged en el mismo puerto que ya tiene otras VLANs tagged. No hay concepto separado de "native vlan".',
                    ],
                ],
            ],

            // -----------------------------------------------------------------
            'stacking' => [
                'title'    => 'Stack (equipos apilados)',
                'commands' => [
                    [
                        'intent'  => 'Formato de puerto en un stack (slot:puerto)',
                        'command' => '<slot>:<puerto>',
                        'notes'   => 'En un stack, los puertos se referencian como slot:puerto. Ej: 1:1, 2:5, 3:24. Slot 1 es el master.',
                    ],
                    [
                        'intent'  => 'Asignar puerto de stack como acceso untagged',
                        'command' => 'configure vlan <nombre_vlan> add ports <slot>:<puerto> untagged',
                        'notes'   => 'Ej: configure vlan Usuarios add ports 2:1 untagged',
                    ],
                    [
                        'intent'  => 'Asignar rango de puertos en un slot de stack',
                        'command' => 'configure vlan <nombre_vlan> add ports <slot>:<p_inicio>-<slot>:<p_fin> untagged',
                        'notes'   => 'Ej: configure vlan Usuarios add ports 1:1-1:24 untagged',
                    ],
                    [
                        'intent'  => 'Agregar puertos de todos los slots de stack a una VLAN',
                        'command' => "configure vlan <nombre_vlan> add ports 1:<p_inicio>-1:<p_fin> untagged\nconfigure vlan <nombre_vlan> add ports 2:<p_inicio>-2:<p_fin> untagged",
                        'notes'   => 'Repetir por cada slot (unidad) del stack.',
                    ],
                    [
                        'intent'  => 'Ver estado del stack',
                        'command' => 'show stacking',
                        'notes'   => 'Muestra unidades, roles (master/backup/standby) y estado.',
                    ],
                ],
            ],

            // -----------------------------------------------------------------
            'lacp_lag' => [
                'title'    => 'LACP / Link Aggregation (LAG)',
                'commands' => [
                    [
                        'intent'  => 'Crear grupo LAG/LACP (port sharing)',
                        'command' => 'enable sharing <puerto_master> grouping <p1>,<p2>,<pN> algorithm address-based L3_L4 lacp',
                        'notes'   => 'El puerto master es el primero del grupo y actúa como identificador del LAG. L3_L4 usa IP+puerto para balanceo. Alternativas: L2 (MAC), L3 (IP).',
                    ],
                    [
                        'intent'  => 'Crear LAG estático (sin LACP)',
                        'command' => 'enable sharing <puerto_master> grouping <p1>,<p2>,<pN> algorithm address-based L3',
                        'notes'   => 'Sin la palabra "lacp" al final = LAG estático (equivalente a mode on en Cisco).',
                    ],
                    [
                        'intent'  => 'Ver grupos LAG configurados',
                        'command' => 'show sharing',
                        'notes'   => '',
                    ],
                    [
                        'intent'  => 'Eliminar un grupo LAG',
                        'command' => 'disable sharing <puerto_master>',
                        'notes'   => '',
                    ],
                    [
                        'intent'  => 'Agregar VLANs al puerto master del LAG (igual que a cualquier puerto)',
                        'command' => "configure vlan <nombre_vlan> add ports <puerto_master> tagged\nconfigure vlan <nombre_vlan2> add ports <puerto_master> untagged",
                        'notes'   => 'Las VLANs se asignan al puerto master del LAG, no a los puertos miembros individualmente.',
                    ],
                ],
            ],

            // -----------------------------------------------------------------
            'stp' => [
                'title'    => 'Spanning Tree (STP / RSTP / MSTP)',
                'commands' => [
                    [
                        'intent'  => 'Habilitar STP en el dominio por defecto (s0)',
                        'command' => 'enable stpd s0',
                        'notes'   => 'EXOS usa dominios STP (stpd). s0 es el dominio predeterminado.',
                    ],
                    [
                        'intent'  => 'Configurar modo RSTP en dominio s0',
                        'command' => "configure stpd s0 mode dot1w\nenable stpd s0",
                        'notes'   => 'dot1w = 802.1w (RSTP). Equivalente a "spanning-tree mode rapid-pvst" en Cisco.',
                    ],
                    [
                        'intent'  => 'Configurar modo MSTP',
                        'command' => "configure stpd s0 mode mstp cist\nenable stpd s0",
                        'notes'   => 'Para MSTP se usa cist (Common and Internal Spanning Tree). Requiere configuración adicional de regiones e instancias.',
                    ],
                    [
                        'intent'  => 'Configurar prioridad del bridge STP',
                        'command' => 'configure stpd s0 priority <prioridad>',
                        'notes'   => 'Prioridades válidas: 0, 4096, 8192, 12288, 16384, 20480, 24576, 28672, 32768 (default), 36864, 40960, 45056, 49152, 53248, 57344, 61440.',
                    ],
                    [
                        'intent'  => 'Habilitar PortFast (edge port) en un puerto',
                        'command' => 'configure stpd s0 ports edge <puerto>',
                        'notes'   => 'Equivalente a "spanning-tree portfast" en Cisco. Para puertos de acceso a dispositivos finales.',
                    ],
                    [
                        'intent'  => 'Habilitar BPDU Guard en un puerto',
                        'command' => 'configure stpd s0 ports bpdu-restrict <puerto>',
                        'notes'   => 'Equivalente a "spanning-tree bpduguard enable" en Cisco.',
                    ],
                    [
                        'intent'  => 'Agregar VLAN al dominio STP',
                        'command' => 'configure stpd s0 add vlan <nombre_vlan> ports all',
                        'notes'   => 'Las VLANs deben añadirse al dominio STP para que sean protegidas.',
                    ],
                ],
            ],

            // -----------------------------------------------------------------
            'routing_l3' => [
                'title'    => 'Enrutamiento L3 (Rutas estáticas / OSPF / VRRP)',
                'commands' => [
                    [
                        'intent'  => 'Agregar ruta estática por defecto (default gateway)',
                        'command' => 'configure iproute add default <ip_gateway>',
                        'notes'   => 'Equivalente a "ip default-gateway" o "ip route 0.0.0.0 0.0.0.0" en Cisco.',
                    ],
                    [
                        'intent'  => 'Agregar ruta estática específica',
                        'command' => 'configure iproute add <red_destino>/<prefix> <ip_nexthop>',
                        'notes'   => 'Ej: configure iproute add 10.20.0.0/16 192.168.1.1',
                    ],
                    [
                        'intent'  => 'Habilitar OSPF globalmente',
                        'command' => "enable ospf\nconfigure ospf routerid <ip_router_id>",
                        'notes'   => '',
                    ],
                    [
                        'intent'  => 'Agregar VLAN a área OSPF',
                        'command' => 'configure ospf add vlan <nombre_vlan> area <area_id>',
                        'notes'   => 'Ej: configure ospf add vlan Mgmt area 0.0.0.0 (área backbone)',
                    ],
                    [
                        'intent'  => 'Configurar VRRP en una VLAN',
                        'command' => "create vrrp vlan <nombre_vlan> vrid <id>\nconfigure vrrp vlan <nombre_vlan> vrid <id> priority <0-255>\nconfigure vrrp vlan <nombre_vlan> vrid <id> add <ip_virtual>\nenable vrrp vlan <nombre_vlan> vrid <id>",
                        'notes'   => 'Equivalente a HSRP/VRRP en Cisco. Priority 100 = backup, 200+ = master. IP virtual es la GW de los clientes.',
                    ],
                    [
                        'intent'  => 'DHCP Relay (IP Helper)',
                        'command' => 'configure bootprelay add <ip_servidor_dhcp> vlan <nombre_vlan>',
                        'notes'   => 'Equivalente a "ip helper-address" en Cisco. Redirige DHCP a un servidor externo.',
                    ],
                ],
            ],

            // -----------------------------------------------------------------
            'management' => [
                'title'    => 'Gestión (SNMP / Syslog / NTP / SSH / Usuarios)',
                'commands' => [
                    [
                        'intent'  => 'Configurar nombre del equipo (hostname)',
                        'command' => 'configure snmp sysName "<hostname>"',
                        'notes'   => 'En EXOS el hostname se configura vía SNMP sysName. También: configure snmp sysContact y sysLocation.',
                    ],
                    [
                        'intent'  => 'Configurar SNMP v2c community de solo lectura',
                        'command' => 'configure snmp add community readonly <community_string>',
                        'notes'   => '',
                    ],
                    [
                        'intent'  => 'Configurar SNMP v2c community de lectura/escritura',
                        'command' => 'configure snmp add community readwrite <community_string>',
                        'notes'   => '',
                    ],
                    [
                        'intent'  => 'Configurar servidor Syslog',
                        'command' => 'configure syslog add <ip_syslog>:<514> <local0-7> <severity>',
                        'notes'   => 'Severidades: debug, info, notice, warning, error, critical, alert, emergency. Ej: configure syslog add 10.1.1.100:514 local0 warning',
                    ],
                    [
                        'intent'  => 'Habilitar Syslog',
                        'command' => 'enable syslog',
                        'notes'   => '',
                    ],
                    [
                        'intent'  => 'Configurar servidor NTP',
                        'command' => 'configure ntp server add <ip_ntp>',
                        'notes'   => '',
                    ],
                    [
                        'intent'  => 'Habilitar NTP',
                        'command' => 'enable ntp',
                        'notes'   => '',
                    ],
                    [
                        'intent'  => 'Configurar timezone',
                        'command' => 'configure timezone name <nombre> <offset_minutos>',
                        'notes'   => 'Ej para GMT-5: configure timezone name GMT-5 -300',
                    ],
                    [
                        'intent'  => 'Habilitar SSH v2',
                        'command' => 'enable ssh2',
                        'notes'   => 'Requiere que el equipo tenga la imagen con criptografía. Genera claves automáticamente si no existen.',
                    ],
                    [
                        'intent'  => 'Crear usuario administrador',
                        'command' => 'create account admin <nombre_usuario>',
                        'notes'   => 'Pedirá contraseña interactivamente. Para scripting: create account admin <user> <password>. Perfiles: admin, user.',
                    ],
                    [
                        'intent'  => 'Configurar banner de login',
                        'command' => "configure banner before-login\n<texto_del_banner>\n.",
                        'notes'   => 'El banner termina con un punto en línea sola. Alternativa: configure banner after-login',
                    ],
                ],
            ],

            // -----------------------------------------------------------------
            'security' => [
                'title'    => 'Seguridad (ACL / Port Security / Storm Control)',
                'commands' => [
                    [
                        'intent'  => 'Crear una ACL (policy) para filtrado',
                        'command' => "# Las ACLs en EXOS se crean como archivos de política (.pol)\n# Crear archivo: edit policy <nombre_politica>\n# Contenido de política:\nentry <nombre_entrada> {\n    if {\n        source-address <red>/<prefix>;\n    } then {\n        permit;  # o: deny;\n    }\n}\n# Aplicar a una interfaz:\nconfigure access-list <nombre_politica> any ports <puerto>",
                        'notes'   => 'Las ACLs en EXOS son archivos .pol. No existe equivalente directo a "ip access-list" de Cisco. Se deben crear como archivos de política.',
                    ],
                    [
                        'intent'  => 'Habilitar limitación de MAC por puerto (Port Security)',
                        'command' => "configure port-security ports <puerto> maximum <N>\nconfigure port-security ports <puerto> violation <lock|restrict>",
                        'notes'   => 'Equivalente a "switchport port-security maximum" en Cisco.',
                    ],
                    [
                        'intent'  => 'Habilitar Storm Control en un puerto',
                        'command' => "enable flood-control broadcast ports <puerto>\nconfigure flood-control broadcast ports <puerto> <pps|bps> <threshold>",
                        'notes'   => 'Equivalente a "storm-control broadcast level" en Cisco.',
                    ],
                ],
            ],

            // -----------------------------------------------------------------
            'qos' => [
                'title'    => 'QoS (Calidad de Servicio)',
                'commands' => [
                    [
                        'intent'  => 'Configurar QoS basado en 802.1p (CoS)',
                        'command' => "configure dot1p type <0-7> qosprofile <QP1-QP8>",
                        'notes'   => 'EXOS mapea valores 802.1p a perfiles QoS (QP1-QP8). QP8 = mayor prioridad.',
                    ],
                    [
                        'intent'  => 'Configurar límite de ancho de banda en un puerto',
                        'command' => "configure qosprofile <QP1-QP8> maxbw <porcentaje>% ports <puerto>",
                        'notes'   => '',
                    ],
                    [
                        'intent'  => 'Habilitar QoS en un puerto',
                        'command' => 'enable dot1p examination ports <puerto>',
                        'notes'   => 'Habilita la lectura de la marcación 802.1p en el tráfico entrante.',
                    ],
                ],
            ],

            // -----------------------------------------------------------------
            'mlag' => [
                'title'    => 'MLAG (Multi-switch LAG)',
                'commands' => [
                    [
                        'intent'  => 'Configurar ISC (Inter-Switch Connection) para MLAG',
                        'command' => "configure mlag peer \"<nombre_peer>\" ipaddress <ip_peer> vlan <nombre_vlan_isc>\nconfigure mlag peer \"<nombre_peer>\" alternateipaddress <ip_alt>",
                        'notes'   => 'ISC es el enlace de control entre los dos switches MLAG.',
                    ],
                    [
                        'intent'  => 'Crear un puerto MLAG',
                        'command' => "enable mlag port <puerto_lag> peer \"<nombre_peer>\" id <mlag_id>",
                        'notes'   => 'El puerto LAG debe existir previamente (enable sharing). El mlag_id debe coincidir en ambos peers.',
                    ],
                ],
            ],

        ];
    }

    // -------------------------------------------------------------------------
    // Métodos de filtrado
    // -------------------------------------------------------------------------

    /**
     * Devuelve solo las secciones del diccionario relevantes para la conversión.
     * Fusiona el array estático con las entradas activas de la tabla command_entries.
     *
     * @param array  $features       Features: ['lacp', 'stp', 'ospf', ...]
     * @param string $equipmentType  'standalone' | 'stack' | 'distribution' | 'core'
     * @param string $vendorTarget   Vendor destino (para consulta en DB): 'exos', 'nxos', ...
     */
    public static function getRelevantSections(array $features = [], string $equipmentType = 'standalone', string $vendorTarget = 'exos'): array
    {
        $all = $vendorTarget === 'exos' ? static::get() : [];

        // Siempre incluidas
        $sections = [
            'vlans'        => $all['vlans'],
            'ports_access' => $all['ports_access'],
            'ports_trunk'  => $all['ports_trunk'],
            'management'   => $all['management'],
        ];

        // Stack
        if ($equipmentType === 'stack' || in_array('stack', $features)) {
            $sections['stacking'] = $all['stacking'];
        }

        // LAG / LACP
        if (in_array('lacp', $features) || in_array('lag', $features) || in_array('port-channel', $features)) {
            $sections['lacp_lag'] = $all['lacp_lag'];
        }

        // STP
        if (in_array('stp', $features) || in_array('rstp', $features) || in_array('mstp', $features)) {
            $sections['stp'] = $all['stp'];
        }

        // L3 / enrutamiento
        if (
            in_array('routing', $features) || in_array('ospf', $features) ||
            in_array('bgp', $features)     || in_array('vrrp', $features) ||
            in_array('hsrp', $features)    || in_array('dhcp-relay', $features) ||
            $equipmentType === 'distribution' || $equipmentType === 'core'
        ) {
            $sections['routing_l3'] = $all['routing_l3'];
        }

        // QoS
        if (in_array('qos', $features)) {
            $sections['qos'] = $all['qos'];
        }

        // Seguridad / ACL
        if (in_array('acl', $features) || in_array('port-security', $features) || in_array('storm-control', $features)) {
            $sections['security'] = $all['security'];
        }

        // MLAG
        if (in_array('mlag', $features)) {
            $sections['mlag'] = $all['mlag'];
        }

        // --- Fusionar entradas de la tabla command_entries (legacy, deprecated) ---
        try {
            $dbGroups = \App\Models\CommandEntry::getForVendor($vendorTarget);
            foreach ($dbGroups as $category => $commands) {
                if (isset($sections[$category])) {
                    foreach ($commands as $cmd) {
                        $sections[$category]['commands'][] = $cmd;
                    }
                } else {
                    $sections[$category] = [
                        'title'    => ucwords(str_replace('_', ' ', $category)),
                        'commands' => $commands,
                    ];
                }
            }
        } catch (\Throwable) {
            // Tabla legacy no disponible, continuar
        }

        // --- Fusionar entradas de la tabla vendor_commands (nuevo esquema) ---
        try {
            $vendorSlug = match ($vendorTarget) {
                'exos'  => 'extreme-exos',
                'ios'   => 'cisco-ios',
                'nxos'  => 'cisco-nxos',
                'vrp'   => 'huawei-vrp',
                default => $vendorTarget,
            };

            $newGroups = \App\Models\VendorCommand::promptGroupedFor($vendorSlug);

            // Mapa de feature slug → clave de sección existente
            $featureToSection = [
                'vlan'           => 'vlans',
                'port-access'    => 'ports_access',
                'port-trunk'     => 'ports_trunk',
                'lacp'           => 'lacp_lag',
                'mlag'           => 'mlag',
                'stp-rstp'       => 'stp',
                'stp-mstp'       => 'stp',
                'port-security'  => 'security',
                'storm-control'  => 'security',
                'acl'            => 'security',
                'routing-static' => 'routing_l3',
                'ospf'           => 'routing_l3',
                'bgp'            => 'routing_l3',
                'vrrp'           => 'routing_l3',
                'dhcp-relay'     => 'routing_l3',
                'svi'            => 'routing_l3',
                'qos'            => 'qos',
                'snmp'           => 'management',
                'ntp'            => 'management',
                'syslog'         => 'management',
                'ssh'            => 'management',
                'hostname'       => 'management',
                'aaa'            => 'management',
                'stacking'       => 'stacking',
                'lldp'           => 'management',
            ];

            foreach ($newGroups as $featureSlug => $cmds) {
                $sectionKey = $featureToSection[$featureSlug] ?? $featureSlug;

                foreach ($cmds as $cmd) {
                    $formatted = [
                        'intent'  => $cmd['intent'],
                        'command' => $cmd['syntax'],  // compatible con formato legacy
                        'notes'   => $cmd['notes'] ?? '',
                    ];

                    if (isset($sections[$sectionKey])) {
                        // Evitar duplicados comparando intent
                        $existingIntents = array_column($sections[$sectionKey]['commands'], 'intent');
                        if (! in_array($formatted['intent'], $existingIntents, true)) {
                            $sections[$sectionKey]['commands'][] = $formatted;
                        }
                    } else {
                        // Nueva sección desde vendor_commands
                        $sections[$sectionKey] = [
                            'title'    => ucwords(str_replace(['-', '_'], ' ', $featureSlug)),
                            'commands' => [$formatted],
                        ];
                    }
                }
            }
        } catch (\Throwable) {
            // vendor_commands tabla no disponible aún, continuar con estático
        }

        return $sections;
    }

    /**
     * Convierte las secciones a texto formateado para inyectar en el prompt.
     */
    public static function formatForPrompt(array $sections): string
    {
        $output = "=== DICCIONARIO DE COMANDOS EXOS (REFERENCIA SINTÁCTICA) ===\n";
        $output .= "Usa EXACTAMENTE esta sintaxis. No inventes variaciones.\n\n";

        foreach ($sections as $key => $section) {
            $output .= "## {$section['title']}\n";
            foreach ($section['commands'] as $cmd) {
                $output .= "# Intención: {$cmd['intent']}\n";
                $output .= "{$cmd['command']}\n";
                if (!empty($cmd['notes'])) {
                    $output .= "# NOTA: {$cmd['notes']}\n";
                }
                $output .= "\n";
            }
        }

        $output .= "=== FIN DEL DICCIONARIO ===\n";
        return $output;
    }

    /**
     * Lista de todas las features disponibles para el wizard.
     */
    public static function availableFeatures(): array
    {
        return [
            'lacp'         => 'LACP / Port-Channel / LAG',
            'stp'          => 'STP / RSTP',
            'mstp'         => 'MSTP',
            'mlag'         => 'MLAG (Multi-switch LAG)',
            'ospf'         => 'OSPF',
            'bgp'          => 'BGP',
            'vrrp'         => 'VRRP / HSRP (Gateway redundante)',
            'dhcp-relay'   => 'DHCP Relay (ip helper-address)',
            'qos'          => 'QoS / 802.1p',
            'acl'          => 'ACLs / Listas de acceso',
            'port-security' => 'Port Security',
            'storm-control' => 'Storm Control',
        ];
    }
}
