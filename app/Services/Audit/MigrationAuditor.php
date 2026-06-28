<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\NetworkModel\Entities\ACL;
use App\NetworkModel\Entities\NetworkInterface;
use App\NetworkModel\Entities\ServiceConfig;
use App\NetworkModel\Entities\VRFConfig;
use App\NetworkModel\NetworkDevice;

/**
 * Auditor técnico de migraciones de red.
 *
 * Compara el modelo funcional origen (NetworkDevice) contra el modelo
 * funcional destino (DestinationFunctionalModel) y genera hallazgos
 * detallados por categoría.
 *
 * Principio fundamental: NO evalúa sintaxis — evalúa FUNCIONALIDAD.
 *
 * Categorías auditadas (con pesos en la equivalencia final):
 *   VLANs      (20%) — presencia y nombres de todas las VLANs
 *   Routing    (20%) — SVIs, rutas estáticas, OSPF, BGP
 *   Interfaces (15%) — cobertura de puertos de acceso y trunk
 *   Servicios  (15%) — SNMP, NTP, Syslog, SSH, AAA
 *   STP        (10%) — modo y configuración STP
 *   LACP       (10%) — grupos y miembros de link aggregation
 *   Trunks     ( 5%) — VLANs llevadas en trunks
 *   ACLs       ( 3%) — cobertura de listas de control de acceso
 *   VRFs       ( 2%) — instancias de VRF
 */
class MigrationAuditor
{
    public function __construct(
        private readonly DestinationModelExtractor $extractor,
    ) {}

    /**
     * Ejecuta la auditoría completa.
     *
     * @param NetworkDevice $source          Modelo del equipo origen (ya parseado).
     * @param string        $destinationConfig Texto de la configuración destino generada.
     * @param string        $targetVendor    Slug del vendor destino.
     * @param string        $sourceVendor    Slug del vendor origen.
     */
    public function audit(
        NetworkDevice $source,
        string        $destinationConfig,
        string        $targetVendor    = 'extreme-exos',
        string        $sourceVendor    = 'cisco-ios',
    ): AuditReport {
        // Extraer modelo funcional del destino
        $dest = $this->extractor->extract($destinationConfig, $targetVendor);

        $findings       = [];
        $categoryScores = [];

        // Ejecutar cada categoría de auditoría
        [$f, $s] = $this->auditVlans($source, $dest);
        $findings       = array_merge($findings, $f);
        $categoryScores[AuditFinding::CAT_VLAN] = $s;

        [$f, $s] = $this->auditInterfaces($source, $dest);
        $findings       = array_merge($findings, $f);
        $categoryScores[AuditFinding::CAT_INTERFACE] = $s;

        [$f, $s] = $this->auditTrunks($source, $dest);
        $findings       = array_merge($findings, $f);
        $categoryScores[AuditFinding::CAT_TRUNK] = $s;

        [$f, $s] = $this->auditLacp($source, $dest);
        $findings       = array_merge($findings, $f);
        $categoryScores[AuditFinding::CAT_LACP] = $s;

        [$f, $s] = $this->auditStp($source, $dest, $targetVendor);
        $findings       = array_merge($findings, $f);
        $categoryScores[AuditFinding::CAT_STP] = $s;

        [$f, $s] = $this->auditRouting($source, $dest);
        $findings       = array_merge($findings, $f);
        $categoryScores[AuditFinding::CAT_ROUTING] = $s;

        [$f, $s] = $this->auditAcls($source, $dest, $targetVendor);
        $findings       = array_merge($findings, $f);
        $categoryScores[AuditFinding::CAT_ACL] = $s;

        [$f, $s] = $this->auditVrfs($source, $dest, $targetVendor);
        $findings       = array_merge($findings, $f);
        $categoryScores[AuditFinding::CAT_VRF] = $s;

        [$f, $s] = $this->auditServices($source, $dest);
        $findings       = array_merge($findings, $f);
        $categoryScores[AuditFinding::CAT_SERVICE] = $s;

        // Ordenar hallazgos: críticos primero
        usort($findings, fn (AuditFinding $a, AuditFinding $b) =>
            $this->severityOrder($a->severity) <=> $this->severityOrder($b->severity)
        );

        return AuditReport::build($sourceVendor, $targetVendor, $findings, $categoryScores);
    }

    // ─── VLANs ────────────────────────────────────────────────────

    /** @return array{AuditFinding[], float} */
    private function auditVlans(NetworkDevice $source, DestinationFunctionalModel $dest): array
    {
        $findings = [];
        $score    = 1.0;

        if (empty($source->vlans)) {
            $findings[] = AuditFinding::ok(
                AuditFinding::CAT_VLAN,
                'Sin VLANs en el origen',
                'El equipo origen no tiene VLANs configuradas — no aplica conversión de VLANs'
            );
            return [$findings, 1.0];
        }

        $sourceVlans  = [];
        foreach ($source->vlans as $vlan) {
            if ($vlan->active) {
                $sourceVlans[$vlan->id] = $vlan->name ?: "VLAN{$vlan->id}";
            }
        }

        // Excluir VLAN 1 (Default — existe en destino por defecto)
        unset($sourceVlans[1]);

        $destVlans    = $dest->vlans;
        $totalSource  = count($sourceVlans);
        $missing      = [];
        $renamed      = [];
        $present      = 0;

        foreach ($sourceVlans as $id => $name) {
            if (! isset($destVlans[$id])) {
                $missing[] = "VLAN {$id} ({$name})";
            } else {
                $present++;
                // Verificar si el nombre cambió
                $destName = $destVlans[$id];
                $srcClean = strtolower(str_replace([' ', '-', '_'], '', $name));
                $dstClean = strtolower(str_replace([' ', '-', '_'], '', $destName));

                if ($srcClean !== $dstClean && $name !== '' && $destName !== "VLAN{$id}") {
                    $renamed[] = "VLAN {$id}: '{$name}' → '{$destName}'";
                }
            }
        }

        // Hallazgos por VLANs faltantes
        if (! empty($missing)) {
            $missingStr = implode(', ', array_slice($missing, 0, 10));
            $extra      = count($missing) > 10 ? ' (+' . (count($missing) - 10) . ' más)' : '';

            $findings[] = count($missing) <= 2
                ? AuditFinding::warning(
                    AuditFinding::CAT_VLAN,
                    count($missing) . ' VLAN(s) no encontradas en destino',
                    "Las siguientes VLANs del origen no fueron detectadas en la configuración destino: {$missingStr}{$extra}",
                    "{$totalSource} VLANs en origen",
                    count($destVlans) . ' VLANs en destino',
                    'Verificar si la omisión es intencional o un error de conversión'
                )
                : AuditFinding::critical(
                    AuditFinding::CAT_VLAN,
                    count($missing) . ' VLANs no encontradas en destino',
                    "Múltiples VLANs del origen no aparecen en la configuración destino: {$missingStr}{$extra}",
                    "{$totalSource} VLANs en origen",
                    count($destVlans) . ' VLANs en destino',
                    'Revisar la conversión de VLANs — impacto directo en segmentación de red'
                );
        }

        // Hallazgos por renombrado
        foreach ($renamed as $r) {
            $findings[] = AuditFinding::info(
                AuditFinding::CAT_VLAN,
                'Nombre de VLAN normalizado',
                "El nombre fue adaptado: {$r}",
                null, null,
                'Verificar que el nombre en destino no afecte scripts o sistemas que referencien el nombre original'
            );
        }

        // VLANs adicionales en destino (no en origen)
        $extras = array_diff_key($destVlans, $sourceVlans);
        if (! empty($extras) && count($extras) < 10) {
            $extraStr   = implode(', ', array_map(fn ($id, $n) => "VLAN {$id} ({$n})", array_keys($extras), $extras));
            $findings[] = AuditFinding::info(
                AuditFinding::CAT_VLAN,
                count($extras) . ' VLAN(s) en destino no presentes en origen',
                "VLANs adicionales detectadas en destino: {$extraStr}",
                null, null,
                'Verificar si son VLANs de gestión o infraestructura esperadas'
            );
        }

        if (empty($missing)) {
            $findings[] = AuditFinding::ok(
                AuditFinding::CAT_VLAN,
                "Todas las VLANs convertidas ({$totalSource})",
                "Las {$totalSource} VLANs activas del origen están presentes en la configuración destino"
            );
        }

        $score = $totalSource > 0 ? round($present / $totalSource, 3) : 1.0;
        return [$findings, $score];
    }

    // ─── Interfaces ───────────────────────────────────────────────

    /** @return array{AuditFinding[], float} */
    private function auditInterfaces(NetworkDevice $source, DestinationFunctionalModel $dest): array
    {
        $findings = [];

        $sourceAccess = count(array_filter(
            $source->interfaces,
            fn (NetworkInterface $i) => $i->mode === 'access' && $i->isPhysical() && $i->lagGroupId === null
        ));
        $sourceTrunk  = count(array_filter(
            $source->interfaces,
            fn (NetworkInterface $i) => $i->mode === 'trunk' && $i->isPhysical() && $i->lagGroupId === null
        ));
        $sourceSvi    = count(array_filter(
            $source->interfaces,
            fn (NetworkInterface $i) => $i->isSVI()
        ));

        $destAccess   = $dest->totalAccessPorts;
        $destTrunk    = $dest->totalTrunkPorts;
        $destSvi      = count($dest->svisWithIp);

        // Puertos de acceso
        if ($sourceAccess > 0) {
            $ratio      = $destAccess / $sourceAccess;
            $ratioRound = round($ratio * 100);

            if ($destAccess === 0) {
                $findings[] = AuditFinding::critical(
                    AuditFinding::CAT_INTERFACE,
                    'Sin puertos de acceso en destino',
                    "El origen tiene {$sourceAccess} puertos de acceso pero no se detectaron asignaciones untagged en destino",
                    "{$sourceAccess} puertos access", "0 puertos untagged",
                    'Verificar la generación de asignaciones de puertos a VLANs'
                );
            } elseif ($ratio < 0.8) {
                $findings[] = AuditFinding::warning(
                    AuditFinding::CAT_INTERFACE,
                    "Cobertura de puertos de acceso: {$ratioRound}%",
                    "Se esperaban {$sourceAccess} puertos de acceso, se detectaron {$destAccess} asignaciones untagged",
                    "{$sourceAccess} puertos access", "{$destAccess} puertos untagged",
                    'Verificar la numeración de puertos y la asignación por VLAN'
                );
            } else {
                $findings[] = AuditFinding::ok(
                    AuditFinding::CAT_INTERFACE,
                    "Puertos de acceso cubiertos ({$destAccess}/{$sourceAccess})"
                );
            }
        }

        // SVIs (interfaces IP de VLAN)
        if ($sourceSvi > 0 && $destSvi === 0) {
            $findings[] = AuditFinding::critical(
                AuditFinding::CAT_INTERFACE,
                'Sin SVIs con IP en destino',
                "El origen tiene {$sourceSvi} interfaces VLAN con IP configurada pero ninguna aparece en destino",
                "{$sourceSvi} SVIs", "0 SVIs",
                'Las SVIs son críticas para el routing inter-VLAN — verificar la conversión'
            );
        } elseif ($sourceSvi > $destSvi) {
            $findings[] = AuditFinding::warning(
                AuditFinding::CAT_INTERFACE,
                "SVIs con IP: {$destSvi} de {$sourceSvi} convertidas",
                "Algunas interfaces VLAN con IP del origen no tienen IP configurada en destino",
                "{$sourceSvi} SVIs con IP", "{$destSvi} SVIs con IP",
                'Verificar qué VLANs necesitan IP para routing inter-VLAN'
            );
        } elseif ($sourceSvi > 0) {
            $findings[] = AuditFinding::ok(
                AuditFinding::CAT_INTERFACE,
                "SVIs con IP convertidas ({$destSvi}/{$sourceSvi})"
            );
        }

        // Score compuesto
        $scores = [];
        if ($sourceAccess > 0) {
            $scores[] = min(1.0, $destAccess / $sourceAccess);
        }
        if ($sourceSvi > 0) {
            $scores[] = min(1.0, $destSvi / $sourceSvi);
        }
        $score = ! empty($scores) ? array_sum($scores) / count($scores) : 1.0;

        return [$findings, round($score, 3)];
    }

    // ─── Trunks ───────────────────────────────────────────────────

    /** @return array{AuditFinding[], float} */
    private function auditTrunks(NetworkDevice $source, DestinationFunctionalModel $dest): array
    {
        $findings = [];

        $trunkIfaces = array_filter(
            $source->interfaces,
            fn (NetworkInterface $i) => $i->mode === 'trunk' && $i->isPhysical()
        );

        if (empty($trunkIfaces)) {
            return [[AuditFinding::ok(AuditFinding::CAT_TRUNK, 'Sin trunks en origen')], 1.0];
        }

        // Recopilar VLANs únicas llevadas en trunks del origen
        $sourceTaggedVlans = [];
        foreach ($trunkIfaces as $iface) {
            foreach ($iface->trunkAllowedVlans as $vid) {
                $sourceTaggedVlans[$vid] = true;
            }
        }

        // VLANs tagged en destino
        $destTaggedVlans = [];
        foreach ($dest->taggedPortsByVlan as $vlanName => $ports) {
            $destTaggedVlans[$vlanName] = count($ports);
        }

        $totalSourceTagged = count($sourceTaggedVlans);
        $totalDestTagged   = count($destTaggedVlans);

        if ($dest->totalTrunkPorts === 0) {
            $findings[] = AuditFinding::critical(
                AuditFinding::CAT_TRUNK,
                'Sin puertos tagged en destino',
                "El origen tiene {$totalSourceTagged} VLANs en trunks pero no se detectaron puertos tagged en destino",
                "{$totalSourceTagged} VLANs tagged", "0 puertos tagged",
                'Verificar la generación de asignaciones tagged por VLAN'
            );
            return [$findings, 0.0];
        }

        $ratio = min(1.0, $totalDestTagged / max(1, $totalSourceTagged));
        $pct   = round($ratio * 100);

        if ($pct < 80) {
            $findings[] = AuditFinding::warning(
                AuditFinding::CAT_TRUNK,
                "Cobertura de trunks: {$pct}%",
                "Se detectaron {$totalDestTagged} VLANs tagged en destino vs {$totalSourceTagged} en origen",
                "{$totalSourceTagged} VLANs en trunks origen",
                "{$totalDestTagged} VLANs en trunks destino",
                'Verificar que todas las VLANs requeridas son llevadas en los trunks'
            );
        } else {
            $findings[] = AuditFinding::ok(
                AuditFinding::CAT_TRUNK,
                "Trunks: {$totalDestTagged}/{$totalSourceTagged} VLANs tagged",
                "Cobertura de {$pct}% en la propagación de VLANs por trunks"
            );
        }

        return [$findings, $ratio];
    }

    // ─── LACP ─────────────────────────────────────────────────────

    /** @return array{AuditFinding[], float} */
    private function auditLacp(NetworkDevice $source, DestinationFunctionalModel $dest): array
    {
        $findings = [];

        if (empty($source->lagGroups)) {
            return [[AuditFinding::ok(AuditFinding::CAT_LACP, 'Sin LAG en origen — no aplica')], 1.0];
        }

        $sourceLagCount  = count($source->lagGroups);
        $destLagCount    = count($dest->lagGroups);

        if ($destLagCount === 0) {
            $findings[] = AuditFinding::critical(
                AuditFinding::CAT_LACP,
                'Grupos LAG no encontrados en destino',
                "El origen tiene {$sourceLagCount} grupo(s) LAG/LACP pero no se detectaron grupos de aggregation en destino",
                "{$sourceLagCount} LAG groups", "0 grupos detectados",
                'Verificar los comandos enable sharing en EXOS o interface lag en Aruba'
            );
            return [$findings, 0.0];
        }

        // Verificar conteo
        if ($destLagCount < $sourceLagCount) {
            $findings[] = AuditFinding::warning(
                AuditFinding::CAT_LACP,
                "LAG: {$destLagCount} de {$sourceLagCount} grupos encontrados",
                "Algunos grupos LAG del origen no fueron detectados en destino",
                "{$sourceLagCount} LAG groups", "{$destLagCount} grupos",
                'Verificar que todos los Port-channel del origen tienen su equivalente en destino'
            );
        } else {
            $findings[] = AuditFinding::ok(
                AuditFinding::CAT_LACP,
                "LACP: {$destLagCount}/{$sourceLagCount} grupos convertidos"
            );
        }

        // Verificar miembros de LAG
        $sourceTotalMembers = array_sum(array_map(fn ($l) => count($l->members), $source->lagGroups));
        $destTotalMembers   = array_sum(array_map(fn ($l) => count($l['members'] ?? []), $dest->lagGroups));

        if ($sourceTotalMembers > 0 && $destTotalMembers === 0) {
            $findings[] = AuditFinding::warning(
                AuditFinding::CAT_LACP,
                'Miembros de LAG sin verificar',
                'No se pudo determinar el número de puertos miembro en la configuración destino',
                "{$sourceTotalMembers} puertos miembro en origen", 'No determinado',
                'Revisar manualmente la composición de cada grupo LAG'
            );
        }

        $score = min(1.0, $destLagCount / $sourceLagCount);
        return [$findings, round($score, 3)];
    }

    // ─── STP ──────────────────────────────────────────────────────

    /** @return array{AuditFinding[], float} */
    private function auditStp(NetworkDevice $source, DestinationFunctionalModel $dest, string $targetVendor): array
    {
        $findings = [];

        if ($source->stp === null) {
            return [[AuditFinding::ok(AuditFinding::CAT_STP, 'STP no detectado en origen')], 1.0];
        }

        $srcMode = $source->stp->mode;

        if (! $dest->stpEnabled) {
            $findings[] = AuditFinding::warning(
                AuditFinding::CAT_STP,
                'STP no detectado en destino',
                "El origen tiene STP configurado ({$srcMode}) pero no se detectó configuración STP en destino",
                "STP modo: {$srcMode}", "No detectado",
                'Verificar que STP está habilitado en el destino — crítico para evitar loops'
            );
            return [$findings, 0.3];
        }

        $destMode = $dest->stpMode ?? 'unknown';

        // Evaluar la conversión de modo STP
        $validConversions = [
            'pvst'       => ['dot1w', 'dot1d', 'mstp', 'rpvst'],  // PVST+ → RSTP/MSTP
            'rapid-pvst' => ['dot1w', 'mstp', 'rpvst'],            // PVST Rapid → RSTP/MSTP
            'rstp'       => ['dot1w', 'rstp'],
            'mstp'       => ['mstp'],
        ];

        $acceptedModes = $validConversions[$srcMode] ?? [];
        $isValidConv   = in_array(strtolower($destMode), $acceptedModes, true);

        if (! $isValidConv && $destMode !== 'unknown') {
            $findings[] = AuditFinding::warning(
                AuditFinding::CAT_STP,
                "Modo STP: conversión a verificar ({$srcMode} → {$destMode})",
                "El modo STP destino '{$destMode}' puede diferir funcionalmente de '{$srcMode}' en origen",
                "STP origen: {$srcMode}", "STP destino: {$destMode}",
                'Verificar comportamiento en el segmento — especialmente si hay otros equipos con PVST+'
            );
        }

        // PVST+ específico — importante advertir sobre la unificación
        if (in_array($srcMode, ['pvst', 'rapid-pvst'], true) && $targetVendor === 'extreme-exos') {
            $findings[] = AuditFinding::info(
                AuditFinding::CAT_STP,
                'PVST+ → RSTP: un dominio STP para todas las VLANs',
                'EXOS no soporta PVST+ (STP por VLAN). Se usa un único dominio STP (s0) para todas las VLANs. '
                . 'La prioridad por VLAN del origen no tiene equivalente directo.',
                "PVST+ con prioridades por VLAN", "RSTP (dot1w) — un único dominio",
                'Verificar que la topología STP resultante es correcta para el diseño de red'
            );
        }

        // MSTP — verificar instancias
        if ($source->stp->isMSTP()) {
            $srcInstances = count($source->stp->instances);
            if ($dest->stpMode !== 'mstp') {
                $findings[] = AuditFinding::warning(
                    AuditFinding::CAT_STP,
                    'MSTP origen no mapeado a MSTP destino',
                    "El origen usa MSTP con {$srcInstances} instancia(s) pero destino usa modo '{$destMode}'",
                    "MSTP — {$srcInstances} instancias", "Destino: {$destMode}",
                    'Verificar si se requiere MSTP en destino para balanceo de tráfico por VLAN'
                );
            } elseif ($dest->mstpRegion) {
                $findings[] = AuditFinding::ok(
                    AuditFinding::CAT_STP,
                    "MSTP configurado — región: {$dest->mstpRegion}"
                );
            }
        }

        // OK general
        if ($isValidConv || $destMode === 'unknown') {
            $findings[] = AuditFinding::ok(
                AuditFinding::CAT_STP,
                "STP presente en destino (modo: {$destMode})"
            );
        }

        $score = $dest->stpEnabled ? ($isValidConv ? 1.0 : 0.7) : 0.3;
        return [$findings, $score];
    }

    // ─── Routing ──────────────────────────────────────────────────

    /** @return array{AuditFinding[], float} */
    private function auditRouting(NetworkDevice $source, DestinationFunctionalModel $dest): array
    {
        $findings = [];
        $scores   = [];

        // ── SVIs con IP (routing inter-VLAN) ─────────────────────
        $sourceSviCount = count(array_filter(
            $source->interfaces,
            fn (NetworkInterface $i) => $i->isSVI() && $i->hasLayer3()
        ));
        $destSviCount   = count($dest->svisWithIp);

        if ($sourceSviCount > 0) {
            $sviRatio = min(1.0, $destSviCount / $sourceSviCount);
            $scores[] = $sviRatio;

            if ($sviRatio < 1.0) {
                $findings[] = AuditFinding::warning(
                    AuditFinding::CAT_ROUTING,
                    "SVIs con IP: {$destSviCount}/{$sourceSviCount} convertidas",
                    "Algunas interfaces de routing inter-VLAN no tienen IP en destino",
                    "{$sourceSviCount} SVIs con IP", "{$destSviCount} SVIs con IP",
                    'Verificar que las VLANs que requieren routing inter-VLAN tienen IP configurada'
                );
            } else {
                $findings[] = AuditFinding::ok(
                    AuditFinding::CAT_ROUTING,
                    "Routing inter-VLAN: {$destSviCount} SVIs con IP convertidas"
                );
            }
        }

        // ── Rutas estáticas ───────────────────────────────────────
        $srcStaticCount = count(array_filter($source->routes, fn ($r) => $r->type === 'static'));

        if ($srcStaticCount > 0) {
            $routeRatio = min(1.0, $dest->staticRouteCount / $srcStaticCount);
            $scores[]   = $routeRatio;

            if ($dest->staticRouteCount === 0) {
                $findings[] = AuditFinding::critical(
                    AuditFinding::CAT_ROUTING,
                    'Rutas estáticas no encontradas en destino',
                    "El origen tiene {$srcStaticCount} ruta(s) estática(s) pero no se detectaron en destino",
                    "{$srcStaticCount} rutas estáticas", "0 rutas",
                    'Las rutas estáticas son críticas — verificar la conversión inmediatamente'
                );
            } elseif ($dest->staticRouteCount < $srcStaticCount) {
                $findings[] = AuditFinding::warning(
                    AuditFinding::CAT_ROUTING,
                    "Rutas estáticas: {$dest->staticRouteCount}/{$srcStaticCount} encontradas",
                    'Puede haber rutas faltantes en la configuración destino',
                    "{$srcStaticCount} rutas", "{$dest->staticRouteCount} rutas",
                    'Verificar que todas las rutas críticas (default, gestión, etc.) están presentes'
                );
            } else {
                $findings[] = AuditFinding::ok(
                    AuditFinding::CAT_ROUTING,
                    "Rutas estáticas: {$dest->staticRouteCount}/{$srcStaticCount} convertidas"
                );
            }
        }

        // ── OSPF ──────────────────────────────────────────────────
        $hasSourceOspf = $source->ospfRouterId !== null || $source->ospfProcessId !== null
            || ! empty(array_filter($source->routes, fn ($r) => $r->type === 'ospf'));

        if ($hasSourceOspf) {
            if (! $dest->ospfEnabled) {
                $findings[] = AuditFinding::critical(
                    AuditFinding::CAT_ROUTING,
                    'OSPF no encontrado en destino',
                    'El origen tiene OSPF configurado pero no se detectó en la configuración destino',
                    "OSPF proceso {$source->ospfProcessId} / router-id {$source->ospfRouterId}",
                    'OSPF no detectado',
                    'OSPF es crítico para el routing dinámico — verificar la conversión'
                );
                $scores[] = 0.0;
            } else {
                // Verificar router-id
                if ($source->ospfRouterId && $dest->ospfRouterId !== $source->ospfRouterId) {
                    $findings[] = AuditFinding::warning(
                        AuditFinding::CAT_ROUTING,
                        'OSPF Router-ID diferente en destino',
                        'El Router-ID OSPF no coincide entre origen y destino',
                        "Router-ID: {$source->ospfRouterId}",
                        "Router-ID: {$dest->ospfRouterId}",
                        'Verificar si el Router-ID debe ser el mismo o puede diferir en la nueva topología'
                    );
                }

                if ($dest->ospfVlanCount > 0) {
                    $findings[] = AuditFinding::ok(
                        AuditFinding::CAT_ROUTING,
                        "OSPF activo con {$dest->ospfVlanCount} interfaz/interfaces configuradas"
                    );
                }
                $scores[] = 0.9;
            }
        }

        // ── BGP ───────────────────────────────────────────────────
        if ($source->bgpAsn !== null) {
            if ($dest->bgpPresent) {
                $findings[] = AuditFinding::ok(
                    AuditFinding::CAT_ROUTING,
                    "BGP AS {$source->bgpAsn} encontrado en destino"
                );
                $scores[] = 1.0;
            } else {
                $findings[] = AuditFinding::critical(
                    AuditFinding::CAT_ROUTING,
                    "BGP AS {$source->bgpAsn} no encontrado en destino",
                    'El origen tiene BGP configurado pero no se detecta en destino. '
                    . 'En EXOS esto es esperado (requiere licencia Advanced Edge).',
                    "BGP ASN: {$source->bgpAsn}",
                    'No detectado / restricción de licencia',
                    'Verificar licenciamiento EXOS Advanced Edge o evaluar alternativas de routing dinámico'
                );
                $scores[] = 0.0;
            }
        }

        // ── DHCP Relay ────────────────────────────────────────────
        $hasDhcpRelay = ! empty(array_filter(
            $source->interfaces,
            fn (NetworkInterface $i) => ! empty($i->helperAddresses)
        ));

        if ($hasDhcpRelay) {
            if (! $dest->dhcpRelayEnabled) {
                $findings[] = AuditFinding::warning(
                    AuditFinding::CAT_ROUTING,
                    'DHCP Relay no detectado en destino',
                    'El origen tiene ip helper-address configurado pero no se detecta equivalente en destino',
                    'DHCP Relay activo', 'No detectado',
                    'Verificar la configuración bootprelay en EXOS o ip helper-address en Aruba'
                );
            } else {
                $findings[] = AuditFinding::ok(
                    AuditFinding::CAT_ROUTING,
                    'DHCP Relay convertido'
                );
            }
        }

        $finalScore = ! empty($scores) ? array_sum($scores) / count($scores) : 1.0;
        return [$findings, round($finalScore, 3)];
    }

    // ─── ACLs ─────────────────────────────────────────────────────

    /** @return array{AuditFinding[], float} */
    private function auditAcls(NetworkDevice $source, DestinationFunctionalModel $dest, string $targetVendor): array
    {
        $findings = [];

        if (empty($source->acls)) {
            return [[AuditFinding::ok(AuditFinding::CAT_ACL, 'Sin ACLs en origen — no aplica')], 1.0];
        }

        $aclCount = count($source->acls);
        $aclNames = implode(', ', array_slice(
            array_map(fn (ACL $a) => $a->name, $source->acls), 0, 5
        ));

        if ($targetVendor === 'extreme-exos') {
            if ($dest->aclRestricted) {
                $findings[] = AuditFinding::info(
                    AuditFinding::CAT_ACL,
                    "ACLs marcadas como restricción en destino ({$aclCount} ACL(s))",
                    'Las ACLs fueron identificadas como restricción crítica en EXOS. '
                    . 'Se requiere licencia Policy para implementar control de acceso. '
                    . "ACLs del origen: {$aclNames}",
                    "{$aclCount} ACL(s) en origen",
                    'Comentario de restricción en destino',
                    'Evaluar adquisición de licencia Policy o implementar control de acceso en otro punto'
                );
                // El score no es 0 porque la restricción fue correctamente documentada
                return [$findings, 0.5];
            } else {
                $findings[] = AuditFinding::critical(
                    AuditFinding::CAT_ACL,
                    "ACLs no convertidas ni documentadas ({$aclCount} ACL(s))",
                    "El origen tiene {$aclCount} ACL(s) que no aparecen ni como restricción en destino: {$aclNames}",
                    "{$aclCount} ACL(s)", "No encontradas en destino",
                    'Las ACLs de seguridad son críticas — verificar si se requiere licencia Policy o implementar alternativas'
                );
                return [$findings, 0.0];
            }
        }

        // Aruba u otros vendors con soporte de ACL
        if ($dest->aclRestricted) {
            $findings[] = AuditFinding::warning(
                AuditFinding::CAT_ACL,
                "ACLs marcadas como pendientes en destino ({$aclCount} ACL(s))",
                "Las ACLs requieren adaptación manual a la sintaxis del vendor destino",
                "{$aclCount} ACL(s)", "Pendientes de conversión manual",
                'Revisar y adaptar las ACLs a la sintaxis del vendor destino'
            );
            return [$findings, 0.5];
        }

        $findings[] = AuditFinding::warning(
            AuditFinding::CAT_ACL,
            "ACLs del origen sin verificar en destino ({$aclCount})",
            "No se pudo confirmar la presencia de las ACLs del origen en la configuración destino",
            "{$aclCount} ACL(s)", "Estado desconocido",
            'Verificar manualmente la implementación de ACLs en el destino'
        );
        return [$findings, 0.3];
    }

    // ─── VRFs ─────────────────────────────────────────────────────

    /** @return array{AuditFinding[], float} */
    private function auditVrfs(NetworkDevice $source, DestinationFunctionalModel $dest, string $targetVendor): array
    {
        $findings = [];

        $nonMgmtVrfs = array_filter(
            $source->vrfs,
            fn (VRFConfig $v) => ! $v->isMgmtVrf()
        );

        if (empty($nonMgmtVrfs)) {
            return [[AuditFinding::ok(AuditFinding::CAT_VRF, 'Sin VRFs en origen — no aplica')], 1.0];
        }

        $vrfCount = count($nonMgmtVrfs);
        $vrfNames = implode(', ', array_slice(
            array_map(fn (VRFConfig $v) => $v->name, $nonMgmtVrfs), 0, 5
        ));

        if ($targetVendor === 'extreme-exos') {
            if ($dest->vrfRestricted) {
                $findings[] = AuditFinding::critical(
                    AuditFinding::CAT_VRF,
                    "VRFs no soportados en EXOS ({$vrfCount} VRF(s))",
                    "EXOS no soporta VRFs en switches estándar (solo VR-Default y VR-Mgmt). "
                    . "VRFs del origen: {$vrfNames}",
                    "{$vrfCount} VRF(s) en origen",
                    'No soportado — comentario de restricción en destino',
                    'Evaluar rediseño de segmentación L3 o migrar a una plataforma EXOS con soporte de Virtual Routing'
                );
            } else {
                $findings[] = AuditFinding::critical(
                    AuditFinding::CAT_VRF,
                    "VRFs sin documentar en destino ({$vrfCount} VRF(s))",
                    "El origen tiene VRFs ({$vrfNames}) que no están ni documentados como restricción en destino",
                    "{$vrfCount} VRF(s)", "No encontrados",
                    'EXOS no soporta VRFs — debe quedar documentado como restricción crítica'
                );
            }
            return [$findings, 0.0]; // Score 0 — VRFs son críticos para segmentación
        }

        // Aruba — soporte parcial
        $findings[] = AuditFinding::warning(
            AuditFinding::CAT_VRF,
            "VRFs requieren verificación en destino ({$vrfCount} VRF(s))",
            "Aruba OS-CX soporta VRFs con soporte parcial según plataforma. VRFs: {$vrfNames}",
            "{$vrfCount} VRF(s)", "Soporte parcial",
            'Verificar soporte de VRF en la plataforma Aruba específica y configurar manualmente'
        );
        return [$findings, 0.5];
    }

    // ─── Servicios ────────────────────────────────────────────────

    /** @return array{AuditFinding[], float} */
    private function auditServices(NetworkDevice $source, DestinationFunctionalModel $dest): array
    {
        $findings = [];
        $scores   = [];

        $serviceTypes = array_map(fn (ServiceConfig $s) => $s->type, $source->services);

        // ── SNMP ──────────────────────────────────────────────────
        if (in_array('snmp', $serviceTypes, true)) {
            if ($dest->snmpPresent) {
                $findings[] = AuditFinding::ok(AuditFinding::CAT_SERVICE, 'SNMP convertido');
                $scores[]   = 1.0;
            } else {
                $findings[] = AuditFinding::warning(
                    AuditFinding::CAT_SERVICE, 'SNMP no detectado en destino',
                    'El origen tiene SNMP configurado pero no se detecta en destino',
                    'SNMP configurado', 'No detectado',
                    'Verificar la configuración SNMP — crítico para monitoreo de red'
                );
                $scores[] = 0.0;
            }
        }

        // ── NTP ───────────────────────────────────────────────────
        if (in_array('ntp', $serviceTypes, true)) {
            if ($dest->ntpPresent) {
                $srcNtp    = collect($source->services)->first(fn ($s) => $s->type === 'ntp');
                $srcSrvCnt = count($srcNtp->config['servers'] ?? []);

                if ($srcSrvCnt > 2 && str_ends_with(config('netconverter.anthropic_model', ''), 'exos')) {
                    $findings[] = AuditFinding::info(
                        AuditFinding::CAT_SERVICE,
                        "NTP: {$dest->ntpServerCount} servidor(es) configurado(s) (origen tenía {$srcSrvCnt})",
                        'EXOS SNTP soporta máximo 2 servidores NTP (primary/secondary)',
                        "{$srcSrvCnt} servidores NTP", "{$dest->ntpServerCount} servidores NTP/SNTP",
                        'Verificar que los 2 servidores configurados son los más críticos'
                    );
                } else {
                    $findings[] = AuditFinding::ok(AuditFinding::CAT_SERVICE, 'NTP/SNTP convertido');
                }
                $scores[] = 1.0;
            } else {
                $findings[] = AuditFinding::warning(
                    AuditFinding::CAT_SERVICE, 'NTP no detectado en destino',
                    'El origen tiene NTP configurado pero no se detecta en destino',
                    'NTP configurado', 'No detectado',
                    'Verificar sincronización de tiempo — crítico para logs, certificados y protocolos'
                );
                $scores[] = 0.0;
            }
        }

        // ── Syslog ────────────────────────────────────────────────
        if (in_array('syslog', $serviceTypes, true)) {
            if ($dest->syslogPresent) {
                $findings[] = AuditFinding::ok(AuditFinding::CAT_SERVICE, 'Syslog convertido');
                $scores[]   = 1.0;
            } else {
                $findings[] = AuditFinding::warning(
                    AuditFinding::CAT_SERVICE, 'Syslog no detectado en destino',
                    'El origen tiene Syslog configurado pero no se detecta en destino',
                    'Syslog configurado', 'No detectado',
                    'Verificar la configuración de logging remoto'
                );
                $scores[] = 0.0;
            }
        }

        // ── SSH ───────────────────────────────────────────────────
        if (in_array('ssh', $serviceTypes, true)) {
            if ($dest->sshPresent) {
                $findings[] = AuditFinding::ok(AuditFinding::CAT_SERVICE, 'SSH habilitado en destino');
                $scores[]   = 1.0;
            } else {
                $findings[] = AuditFinding::warning(
                    AuditFinding::CAT_SERVICE, 'SSH no detectado en destino',
                    'El origen tiene SSH configurado pero no se detecta habilitado en destino',
                    'SSH habilitado', 'No detectado',
                    'Verificar acceso remoto seguro — SSH es el método de gestión recomendado'
                );
                $scores[] = 0.0;
            }
        }

        // ── AAA (TACACS/RADIUS) ───────────────────────────────────
        $hasAaa = in_array('tacacs', $serviceTypes, true) || in_array('radius', $serviceTypes, true)
            || in_array('aaa', $serviceTypes, true);

        if ($hasAaa) {
            $destAaa = $dest->tacacsPresent || $dest->radiusPresent;
            if ($destAaa) {
                $proto = ($dest->tacacsPresent ? 'TACACS+' : '') . ($dest->radiusPresent ? '/RADIUS' : '');
                $findings[] = AuditFinding::ok(
                    AuditFinding::CAT_SERVICE,
                    "AAA convertido ({$proto})"
                );
                $scores[] = 1.0;
            } else {
                $findings[] = AuditFinding::critical(
                    AuditFinding::CAT_SERVICE,
                    'AAA (TACACS+/RADIUS) no detectado en destino',
                    'El origen tiene autenticación centralizada configurada pero no se detecta en destino',
                    'TACACS+/RADIUS configurado', 'No detectado',
                    'Autenticación centralizada es crítica para seguridad — verificar la conversión'
                );
                $scores[] = 0.0;
            }
        }

        if (empty($scores)) {
            return [[AuditFinding::ok(AuditFinding::CAT_SERVICE, 'Sin servicios de gestión en origen')], 1.0];
        }

        $finalScore = array_sum($scores) / count($scores);
        return [$findings, round($finalScore, 3)];
    }

    // ─── Helpers ──────────────────────────────────────────────────

    private function severityOrder(string $severity): int
    {
        return match ($severity) {
            AuditFinding::SEV_CRITICAL => 0,
            AuditFinding::SEV_WARNING  => 1,
            AuditFinding::SEV_INFO     => 2,
            AuditFinding::SEV_OK       => 3,
            default                    => 4,
        };
    }
}
