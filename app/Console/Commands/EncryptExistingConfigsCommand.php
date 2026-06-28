<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Re-cifra los campos source_config y result_config de registros
 * guardados en texto plano ANTES de activar el encrypted cast.
 *
 * CUÁNDO EJECUTAR:
 *   Si la tabla conversions ya tiene datos en texto plano y acabas
 *   de añadir el cast 'encrypted' al modelo Conversion, este comando
 *   migra todos esos registros al formato cifrado.
 *
 *   Si la tabla está vacía o ya estaba cifrada, el comando lo detecta
 *   y no hace nada.
 *
 * USO:
 *   php artisan netconverter:encrypt-configs
 *   php artisan netconverter:encrypt-configs --dry-run   # solo cuenta registros
 *
 * SEGURIDAD:
 *   - Procesa en lotes de 50 para evitar consumo excesivo de memoria.
 *   - Lee en texto plano vía DB::table() (bypass del modelo y su cast).
 *   - Escribe cifrado vía DB::table() (sin activar el cast dos veces).
 *   - Es idempotente: detecta registros ya cifrados y los omite.
 */
class EncryptExistingConfigsCommand extends Command
{
    protected $signature = 'netconverter:encrypt-configs
                            {--dry-run : Solo muestra cuántos registros se procesarían}
                            {--batch=50 : Tamaño del lote de procesamiento}';

    protected $description = 'Cifra los registros de conversiones existentes en texto plano';

    public function handle(): int
    {
        $dryRun    = $this->option('dry-run');
        $batchSize = (int) $this->option('batch');

        $this->info('');
        $this->info('NetConverter — Cifrado de configuraciones en base de datos');
        $this->info('─────────────────────────────────────────────────────────');

        $total      = DB::table('conversions')->count();
        $processed  = 0;
        $skipped    = 0;
        $errors     = 0;

        $this->info("Total de registros: {$total}");

        if ($total === 0) {
            $this->info('No hay registros que procesar.');
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->warn("Modo dry-run: no se realizarán cambios.");
        }

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        DB::table('conversions')->orderBy('id')->chunk($batchSize, function ($rows) use (
            $dryRun, &$processed, &$skipped, &$errors, $bar
        ) {
            foreach ($rows as $row) {
                try {
                    $sourceRaw = $row->source_config;
                    $resultRaw = $row->result_config;

                    // Detectar si ya está cifrado intentando descifrarlo.
                    // Crypt::decryptString() lanza DecryptException si no es cifrado válido.
                    $alreadyEncrypted = $this->isAlreadyEncrypted($sourceRaw);

                    if ($alreadyEncrypted) {
                        $skipped++;
                        $bar->advance();
                        continue;
                    }

                    if (! $dryRun) {
                        DB::table('conversions')->where('id', $row->id)->update([
                            'source_config' => Crypt::encryptString((string) $sourceRaw),
                            'result_config' => Crypt::encryptString((string) $resultRaw),
                        ]);
                    }

                    $processed++;
                } catch (\Throwable $e) {
                    $errors++;
                    $this->newLine();
                    $this->error("Error en registro #{$row->id}: {$e->getMessage()}");
                }

                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Cifrados', 'Ya cifrados (omitidos)', 'Errores'],
            [[$processed, $skipped, $errors]]
        );

        if ($errors > 0) {
            $this->error("Se produjeron {$errors} errores. Revisa los IDs afectados.");
            return self::FAILURE;
        }

        if ($dryRun) {
            $this->info("Dry-run completado. Ejecuta sin --dry-run para aplicar el cifrado.");
        } else {
            $this->info("Cifrado completado correctamente.");
        }

        return self::SUCCESS;
    }

    private function isAlreadyEncrypted(?string $value): bool
    {
        if ($value === null) {
            return true; // nulo no necesita cifrado
        }

        try {
            Crypt::decryptString($value);
            return true;
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            return false;
        }
    }
}
