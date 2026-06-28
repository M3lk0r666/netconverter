<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ConversionRestriction;
use App\Models\Feature;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

/**
 * Restricciones y limitaciones conocidas entre fabricantes.
 *
 * Documenta incompatibilidades, pérdidas de funcionalidad
 * y workarounds para los pares:
 *   - cisco-ios → extreme-exos
 *   - cisco-ios → aruba-oscx
 *   - extreme-exos → cisco-ios
 */
class ConversionRestrictionSeeder extends Seeder
{
    public function run(): void
    {
        $vendors  = Vendor::pluck('id', 'slug')->toArray();
        $features = Feature::pluck('id', 'slug')->toArray();

        $ciosId  = $vendors['cisco-ios']    ?? null;
        $exosId  = $vendors['extreme-exos'] ?? null;
        $arubaId = $vendors['aruba-oscx']   ?? null;

        if ($ciosId && $exosId) {
            $this->seedCiscoToExosRestrictions($ciosId, $exosId, $features);
        }
        if ($ciosId && $arubaId) {
            $this->seedCiscoToArubaRestrictions($ciosId, $arubaId, $features);
        }
        if ($exosId && $ciosId) {
            $this->seedExosToCiscoRestrictions($exosId, $ciosId, $features);
        }
    }

    // ═══════════════════════════════════════════════════════════════════
    // CISCO IOS → EXTREME EXOS
    // ═══════════════════════════════════════════════════════════════════

    private function seedCiscoToExosRestrictions(int $srcId, int $dstId, array $features): void
    {
        $restrictions = [

            [
                'feature_id'       => $features['acl'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_LICENSE_REQUIRED,
                'title'            => 'ACLs requieren módulo Policy (licencia)',
                'description'      => 'Extreme EXOS no incluye ACLs en la licencia base. Las políticas de acceso requieren el módulo "Policy" que es una licencia adicional. Sin este módulo, los comandos de política no estarán disponibles.',
                'workaround'       => "1. Adquirir licencia Policy para el switch EXOS destino.\n2. Alternativa: implementar filtrado básico con 'configure access-list' si la versión lo permite.\n3. Para control de plano de gestión, usar restrict-source-ip.\n4. Considerar que EXOS tiene protección básica contra ataques DoS sin licencia adicional.",
                'severity'         => ConversionRestriction::SEVERITY_CRITICAL,
            ],
            [
                'feature_id'       => $features['vrf'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_UNSUPPORTED,
                'title'            => 'VRF no soportado en EXOS (solo VR-Default y VR-Mgmt)',
                'description'      => 'Extreme EXOS no soporta VRF (Virtual Routing and Forwarding) en el sentido de IOS. Solo existen dos Virtual Routers predefinidos: VR-Default (tráfico de datos) y VR-Mgmt (gestión out-of-band). No es posible crear VRFs adicionales como en IOS.',
                'workaround'       => "1. Si el VRF es solo de gestión OOB: mapear al VR-Mgmt de EXOS.\n2. Si los VRFs separan tráfico de producción: evaluar segmentación por VLANs.\n3. Para segmentación avanzada multi-tenant: considerar EVPN/VXLAN (requiere licencia).\n4. Documentar las interfaces afectadas para revisión manual obligatoria.",
                'severity'         => ConversionRestriction::SEVERITY_CRITICAL,
            ],
            [
                'feature_id'       => $features['qos'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_PARTIAL,
                'title'            => 'QoS jerárquico no compatible — modelo DiffServ simplificado',
                'description'      => 'EXOS no implementa QoS jerárquico (class-map → policy-map → service-policy de IOS). EXOS usa un modelo DiffServ simplificado con colas de hardware y perfiles de scheduling. La granularidad de la clasificación y el scheduling es menor.',
                'workaround'       => "1. Mapear los class-maps de IOS a perfiles DSCP de EXOS.\n2. Usar 'configure diffserv' para habilitar el modelo DiffServ en EXOS.\n3. Las prioridades de colas IOS (priority, bandwidth) se mapean a los 8 CoS de EXOS.\n4. QoS voip: configure qosprofile qp7 para asignar mayor prioridad.\n5. Policing: configure meter {name} rate {kbps} action drop.",
                'severity'         => ConversionRestriction::SEVERITY_WARNING,
            ],
            [
                'feature_id'       => $features['bgp'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_LICENSE_REQUIRED,
                'title'            => 'BGP requiere licencia Advanced Edge o superior',
                'description'      => 'BGP en Extreme EXOS requiere la licencia "Advanced Edge" o "Core" para ser utilizado. Con la licencia base solo están disponibles protocolos L2 y OSPF básico.',
                'workaround'       => "1. Verificar la licencia instalada con: show licenses\n2. Adquirir licencia Advanced Edge si se requiere BGP.\n3. Alternativa: convertir rutas BGP a estáticas si la topología lo permite.\n4. Documentar todos los vecinos BGP para revisión post-migración.",
                'severity'         => ConversionRestriction::SEVERITY_CRITICAL,
            ],
            [
                'feature_id'       => $features['vlan'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_SYNTAX_DIFF,
                'title'            => 'Nombres de VLAN únicos globalmente en EXOS',
                'description'      => 'En EXOS, cada VLAN debe tener un nombre único en todo el sistema. En IOS es posible que VLANs en diferentes VRFs tengan el mismo nombre, o que simplemente se repitan nombres similares. En EXOS esto generará un error de configuración.',
                'workaround'       => "1. Revisar todos los nombres de VLAN antes de migrar.\n2. Renombrar VLANs duplicadas usando sufijos: DATA, VOICE_1, VOICE_2.\n3. La VLAN 1 en EXOS se llama 'Default' — no se puede renombrar y ya existe.\n4. Evitar espacios en nombres; usar guión_bajo o CamelCase.",
                'severity'         => ConversionRestriction::SEVERITY_WARNING,
            ],
            [
                'feature_id'       => $features['stp'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_SYNTAX_DIFF,
                'title'            => 'PVST+ no soportado — una sola instancia STP por dominio',
                'description'      => 'EXOS no implementa Per-VLAN Spanning Tree Plus (PVST+) de Cisco. Solo existe una instancia STP por dominio de switching. Si el diseño depende de diferentes topologías STP por VLAN, debe migrarse a MSTP.',
                'workaround'       => "1. Consolidar todas las VLANs en una instancia RSTP si el diseño lo permite.\n2. Implementar MSTP en EXOS para agrupar VLANs en instancias lógicas.\n3. Verificar que los root bridges sean equivalentes en todas las VLANs consolidadas.\n4. Revisar port costs y prioridades de puertos en el nuevo modelo.",
                'severity'         => ConversionRestriction::SEVERITY_WARNING,
            ],
            [
                'feature_id'       => $features['management'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_SYNTAX_DIFF,
                'title'            => 'Numeración de puertos diferente en EXOS',
                'description'      => 'EXOS usa numeración simple (1, 2, 3...) para standalone o slot:port (1:1, 1:2) para stacks. IOS usa GigabitEthernet1/0/1, FastEthernet0/1, etc. La numeración NO se puede traducir automáticamente sin conocer el modelo exacto del equipo destino.',
                'workaround'       => "1. Documentar el mapeo de puertos IOS → EXOS antes de la migración.\n2. Solicitar el datasheet del equipo EXOS destino para conocer el orden de puertos.\n3. En stacks EXOS, el formato es: slot:puerto (1:1 = Slot 1, Puerto 1).\n4. La conversión generará comentarios con los puertos IOS originales para facilitar el mapeo.",
                'severity'         => ConversionRestriction::SEVERITY_WARNING,
            ],
            [
                'feature_id'       => $features['lacp'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_SYNTAX_DIFF,
                'title'            => 'MLAG en EXOS vs Port-Channel multi-chassis',
                'description'      => 'IOS puede tener Port-Channels que cruzan múltiples chasis (VSS, StackWise). EXOS usa MLAG (Multi-Switch Link Aggregation) para el equivalente, que tiene una arquitectura y configuración completamente diferente.',
                'workaround'       => "1. Identificar si los Port-Channels en IOS son single-chassis o multi-chassis.\n2. Para Port-Channels single-chassis: la conversión a 'enable sharing' es directa.\n3. Para Port-Channels multi-chassis (VSS/StackWise): configurar MLAG en EXOS.\n4. MLAG requiere un enlace ISL dedicado entre los dos switches EXOS.",
                'severity'         => ConversionRestriction::SEVERITY_WARNING,
                'min_resolved_version' => null,
            ],
            [
                'feature_id'       => null,
                'restriction_type' => ConversionRestriction::TYPE_SYNTAX_DIFF,
                'title'            => 'NTP completo vs SNTP en EXOS legacy',
                'description'      => 'Versiones de EXOS anteriores a 30.x implementan SNTP (Simple NTP), no NTP completo. Esto implica que algunas configuraciones NTP avanzadas (autenticación, stratum, refclock) no son posibles. EXOS 30.x+ incluye NTP completo.',
                'workaround'       => "1. Para EXOS < 30.x: usar SNTP con 'configure sntp-client' (solo cliente).\n2. Para EXOS ≥ 30.x: 'configure ntp' soporta NTP completo incluyendo autenticación.\n3. Si se requiere NTP con autenticación en EXOS legacy, usar un servidor NTP intermedio.\n4. Verificar la versión del EXOS destino antes de diseñar la configuración NTP.",
                'severity'         => ConversionRestriction::SEVERITY_INFO,
                'min_resolved_version' => '30.1',
            ],

        ];

        foreach ($restrictions as $data) {
            ConversionRestriction::firstOrCreate(
                [
                    'source_vendor_id' => $srcId,
                    'target_vendor_id' => $dstId,
                    'title'            => $data['title'],
                ],
                array_merge($data, [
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

    private function seedCiscoToArubaRestrictions(int $srcId, int $dstId, array $features): void
    {
        $restrictions = [
            [
                'feature_id'       => $features['acl'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_SYNTAX_DIFF,
                'title'            => 'ACLs — sintaxis diferente en Aruba OS-CX',
                'description'      => 'Aruba OS-CX soporta ACLs pero con una sintaxis diferente a IOS. Los access-list de IOS se convierten en "access-list" de OS-CX, pero la aplicación a interfaces y el modelo de evaluación difieren.',
                'workaround'       => "1. Aruba OS-CX usa: access-list ip {name} + {seq} {action} {proto} {src} {dst}.\n2. Aplicar a interfaz: apply access-list ip {name} {in|out}.\n3. Revisar el orden de las ACEs — la evaluación es top-down como en IOS.\n4. Los 'deny any' implícitos al final también existen en Aruba OS-CX.",
                'severity'         => ConversionRestriction::SEVERITY_WARNING,
            ],
            [
                'feature_id'       => $features['vrf'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_PARTIAL,
                'title'            => 'VRF soportado pero con limitaciones en Aruba OS-CX',
                'description'      => 'Aruba OS-CX soporta VRF, pero algunas características avanzadas de VRF de IOS (route leaking, VRF-Lite con MPLS) pueden no estar disponibles dependiendo de la licencia y versión.',
                'workaround'       => "1. VRF básico (vrf {name} + route-distinguisher) es soportado en OS-CX.\n2. Verificar la licencia Advanced: show system | include License.\n3. MPLS VPN no está disponible en la mayoría de los modelos OS-CX de acceso.",
                'severity'         => ConversionRestriction::SEVERITY_WARNING,
            ],
            [
                'feature_id'       => $features['stp'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_SYNTAX_DIFF,
                'title'            => 'PVST+ se convierte a MSTP en Aruba OS-CX',
                'description'      => 'Aruba OS-CX no implementa PVST+ de Cisco. El equivalente es MSTP. La conversión requiere agrupar las VLANs en instancias MST.',
                'workaround'       => "1. Aruba OS-CX soporta MSTP nativo: spanning-tree mode mstp.\n2. Para RSTP: spanning-tree mode rapid-pvst (compatible con IOS).\n3. Para agrupar VLANs en instancias MSTP: spanning-tree instance {id} vlan {list}.",
                'severity'         => ConversionRestriction::SEVERITY_INFO,
            ],
        ];

        foreach ($restrictions as $data) {
            ConversionRestriction::firstOrCreate(
                [
                    'source_vendor_id' => $srcId,
                    'target_vendor_id' => $dstId,
                    'title'            => $data['title'],
                ],
                array_merge($data, [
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

    private function seedExosToCiscoRestrictions(int $srcId, int $dstId, array $features): void
    {
        $restrictions = [
            [
                'feature_id'       => $features['vlan'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_SYNTAX_DIFF,
                'title'            => 'Nombres de VLAN EXOS pueden no ser válidos en IOS',
                'description'      => 'Los nombres de VLAN en EXOS permiten hasta 32 caracteres. IOS limita los nombres de VLAN a 32 caracteres también, pero puede haber incompatibilidades con caracteres especiales o guiones bajos que EXOS permite y que deben verificarse.',
                'workaround'       => "1. Revisar nombres de VLAN con caracteres especiales.\n2. Sustituir guión_bajo por espacio o guión en IOS si se prefiere.\n3. La VLAN 'Default' de EXOS se convierte a 'vlan 1' (VLAN 1 de IOS no tiene nombre por defecto).",
                'severity'         => ConversionRestriction::SEVERITY_INFO,
            ],
            [
                'feature_id'       => $features['management'] ?? null,
                'restriction_type' => ConversionRestriction::TYPE_SYNTAX_DIFF,
                'title'            => 'Numeración de puertos EXOS no se mapea automáticamente a IOS',
                'description'      => 'EXOS usa numeración de puertos simple (1, 2...) o slot:port (1:1, 1:2). IOS requiere la nomenclatura completa del tipo de interfaz (GigabitEthernet1/0/1, etc.). El mapeo es específico del modelo de equipo destino.',
                'workaround'       => "1. Documentar el mapeo de puertos EXOS → IOS con el datasheet del equipo destino.\n2. La conversión incluirá comentarios con el puerto EXOS original.\n3. Para routers Cisco: FastEthernet 0/0, 0/1... o GigabitEthernet 0/0...\n4. Para switches Cisco: GigabitEthernet 1/0/1, 1/0/2...",
                'severity'         => ConversionRestriction::SEVERITY_WARNING,
            ],
        ];

        foreach ($restrictions as $data) {
            ConversionRestriction::firstOrCreate(
                [
                    'source_vendor_id' => $srcId,
                    'target_vendor_id' => $dstId,
                    'title'            => $data['title'],
                ],
                array_merge($data, [
                    'source_vendor_id' => $srcId,
                    'target_vendor_id' => $dstId,
                    'active'           => true,
                ])
            );
        }
    }
}
