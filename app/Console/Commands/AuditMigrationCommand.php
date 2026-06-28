<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Conversion;
use App\NetworkModel\NetworkDevice;
use App\Parsers\ParserFactory;
use App\Services\Audit\AuditFinding;
use App\Services\Audit\DestinationModelExtractor;
use App\Services\Audit\MigrationAuditor;
use Illuminate\Console\Command;

/**
 * Comando de auditoría técnica de migraciones de red.
 *
 * USO:
 *   # Auditar una conversión existente por ID de base de datos:
 *   php artisan audit:migration --conversion=42
 *
 *   # Auditar desde archivos:
 *   php artisan audit:migration --source=switch.cfg --generated=switch-exos.cfg
 *
 *   # Solo el resumen ejecutivo:
 *   php artisan audit:migration --conversion=42 --summary
 *
 *   # Exportar a JSON:
 *   php artisan audit:migration --conversion=42 --json
 *
 * NOTA: Evalúa FUNCIONALIDAD, no sintaxis.
 * Compara el modelo origen vs el modelo destino en términos de:
 *   VLANs, Interfaces, Trunks, LACP, STP, ACLs, Routing, VRFs, Servicios
 */
class AuditMigrationCommand extends Command
{
    protected $signature = 'audit:migration
                            {--conversion=   : ID de conversión en base de datos}
                            {--source=       : Ruta al archivo de configuración origen}
                            {--generated=    : Ruta al archivo de configuración destino generada}
                            {--target=extreme-exos : Vendor destino (extreme-exos | aruba-os-cx)}
                            {--summary       : Solo mostrar resumen ejecutivo}
                            {--json          : Exportar reporte completo en JSON}';

    protected $description = 'Audita la equivalencia funcional de una migración de red';

    public function handle(MigrationAuditor $auditor): int
    {
        $this->info('');
        $this->info('╔══════════════════════════════════════════════════════════════╗');
        $this->info('║       NetConverter — Auditor de Migraciones de Red           ║');
        $this->info('╚══════════════════════════════════════════════════════════════╝');
        $this->info('');

        // ── Obtener configuraciones ─────────────────────────────────
        [$sourceConfig, $generatedConfig, $sourceVendor, $targetVendor] = $this->resolveInputs();

        if ($sourceConfig === null || $generatedConfig === null) {
            return self::FAILURE;
        }

        // ── Parsear origen ──────────────────────────────────────────
        $this->line("  Parseando configuración origen...");

        try {
            $networkDevice  = ParserFactory::parse($sourceConfig);
            $sourceVendor   = $networkDevice->detectedVendor ?: $sourceVendor;
        } catch (\Throwable $e) {
            $this->error("Error al parsear configuración origen: {$e->getMessage()}");
            return self::FAILURE;
        }

        $features = $networkDevice->detectedFeatures();
        $this->line("  Vendor detectado  : <comment>{$sourceVendor}</comment>");
        $this->line("  Rol inferido       : <comment>{$networkDevice->role}</comment>");
        $this->line("  Features detectadas: <comment>" . implode(', ', $features) . "</comment>");
        $this->line("  Vendor destino     : <comment>{$targetVendor}</comment>");
        $this->newLine();

        // ── Ejecutar auditoría ──────────────────────────────────────
        $this->line("  Ejecutando auditoría funcional...");

        $report = $auditor->audit(
            source:            $networkDevice,
            destinationConfig: $generatedConfig,
            targetVendor:      $targetVendor,
            sourceVendor:      $sourceVendor,
        );

        // ── Exportar JSON si se solicitó ────────────────────────────
        if ($this->option('json')) {
            $this->line(json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }

        // ── Mostrar reporte ─────────────────────────────────────────
        $this->newLine();

        if ($this->option('summary')) {
            $this->showSummary($report);
        } else {
            $this->showFullReport($report);
        }

        return self::SUCCESS;
    }

    // ─── Resolución de inputs ────────────────────────────────────

    private function resolveInputs(): array
    {
        $targetVendor = $this->option('target') ?? 'extreme-exos';
        $sourceVendor = 'cisco-ios';

        // Opción 1: por ID de conversión en BD
        if ($conversionId = $this->option('conversion')) {
            /** @var Conversion|null $conversion */
            $conversion = Conversion::find($conversionId);

            if (! $conversion) {
                $this->error("Conversión #{$conversionId} no encontrada en base de datos.");
                return [null, null, $sourceVendor, $targetVendor];
            }

            $sourceConfig    = $conversion->source_config;
            $generatedConfig = $conversion->result_config;
            $sourceVendor    = $conversion->source_vendor ?? 'cisco-ios';
            $targetVendor    = $conversion->target_vendor ?? $targetVendor;

            if (empty($sourceConfig) || empty($generatedConfig)) {
                $this->error("La conversión #{$conversionId} no tiene configuración origen o destino.");
                return [null, null, $sourceVendor, $targetVendor];
            }

            $this->line("  Conversión #{$conversionId} cargada desde base de datos");
            return [$sourceConfig, $generatedConfig, $sourceVendor, $targetVendor];
        }

        // Opción 2: por archivos
        $sourcePath    = $this->option('source');
        $generatedPath = $this->option('generated');

        if (! $sourcePath || ! $generatedPath) {
            $this->error('Debe indicar --conversion=ID  o  --source=FILE --generated=FILE');
            return [null, null, $sourceVendor, $targetVendor];
        }

        if (! file_exists($sourcePath)) {
            $this->error("Archivo origen no encontrado: {$sourcePath}");
            return [null, null, $sourceVendor, $targetVendor];
        }

        if (! file_exists($generatedPath)) {
            $this->error("Archivo destino no encontrado: {$generatedPath}");
            return [null, null, $sourceVendor, $targetVendor];
        }

        $this->line("  Origen  : {$sourcePath}");
        $this->line("  Destino : {$generatedPath}");

        return [
            file_get_contents($sourcePath),
            file_get_contents($generatedPath),
            $sourceVendor,
            $targetVendor,
        ];
    }

    // ─── Presentación del reporte ────────────────────────────────

    private function showSummary(\App\Services\Audit\AuditReport $report): void
    {
        $icon = $report->riskIcon();

        $this->info("══════════════════════════════════════════════");
        $this->info("  RESUMEN EJECUTIVO");
        $this->info("══════════════════════════════════════════════");
        $this->newLine();

        $this->line(sprintf(
            "  Equivalencia funcional: <comment>%.1f%%</comment>   Riesgo: %s <comment>%s</comment>",
            $report->equivalencePercent,
            $icon,
            strtoupper($report->riskLevel)
        ));

        $this->newLine();
        $this->line("  Hallazgos:");
        $this->line("    🔴 Críticos  : <comment>{$report->criticalCount()}</comment>");
        $this->line("    ⚠️  Advertencias: <comment>{$report->warningCount()}</comment>");
        $this->line("    ℹ️  Informativos: <comment>" . count($report->findingsBySeverity(AuditFinding::SEV_INFO)) . "</comment>");
        $this->line("    ✅ OK         : <comment>" . count($report->findingsBySeverity(AuditFinding::SEV_OK)) . "</comment>");

        $this->newLine();
        $this->line("  Equivalencia por categoría:");

        foreach ($report->categoryScores as $cat => $score) {
            $pct  = round($score * 100);
            $bar  = str_repeat('█', (int) ($pct / 10)) . str_repeat('░', 10 - (int) ($pct / 10));
            $color = $pct >= 90 ? 'info' : ($pct >= 70 ? 'comment' : 'error');
            $this->line(sprintf(
                "    %-12s %s <{$color}>%3d%%</{$color}>",
                $cat, $bar, $pct
            ));
        }
    }

    private function showFullReport(\App\Services\Audit\AuditReport $report): void
    {
        $this->showSummary($report);
        $this->newLine();

        // Hallazgos críticos
        $criticals = $report->findingsBySeverity(AuditFinding::SEV_CRITICAL);
        if (! empty($criticals)) {
            $this->error("══ HALLAZGOS CRÍTICOS ══════════════════════════════════════════");
            $this->newLine();
            foreach ($criticals as $f) {
                $this->line("  🔴 <error>[{$f->category}]</error> {$f->title}");
                $this->line("     {$f->description}");
                if ($f->sourceValue) {
                    $this->line("     Origen  : <comment>{$f->sourceValue}</comment>");
                }
                if ($f->targetValue) {
                    $this->line("     Destino : <comment>{$f->targetValue}</comment>");
                }
                if ($f->recommendation) {
                    $this->line("     <info>► {$f->recommendation}</info>");
                }
                $this->newLine();
            }
        }

        // Advertencias
        $warnings = $report->findingsBySeverity(AuditFinding::SEV_WARNING);
        if (! empty($warnings)) {
            $this->warn("══ ADVERTENCIAS ════════════════════════════════════════════════");
            $this->newLine();
            foreach ($warnings as $f) {
                $this->line("  ⚠️  <comment>[{$f->category}]</comment> {$f->title}");
                $this->line("     {$f->description}");
                if ($f->recommendation) {
                    $this->line("     <info>► {$f->recommendation}</info>");
                }
                $this->newLine();
            }
        }

        // Informativos
        $infos = $report->findingsBySeverity(AuditFinding::SEV_INFO);
        if (! empty($infos)) {
            $this->info("══ INFORMATIVOS ════════════════════════════════════════════════");
            foreach ($infos as $f) {
                $this->line("  ℹ️  [{$f->category}] {$f->title}");
                $this->line("     {$f->description}");
                $this->newLine();
            }
        }

        // OK
        $oks = $report->findingsBySeverity(AuditFinding::SEV_OK);
        if (! empty($oks)) {
            $this->info("══ CONVERSIONES CORRECTAS ══════════════════════════════════════");
            foreach ($oks as $f) {
                $this->line("  ✅ [{$f->category}] {$f->title}");
            }
        }

        $this->newLine();
        $this->line("  <comment>Generado: {$report->generatedAt}</comment>");
    }
}
