<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * El orden importa: los seeders tienen dependencias entre sí.
     *   1. Vendors   → base de fabricantes
     *   2. Features  → catálogo de funcionalidades
     *   3. VendorFeatures → soporte por fabricante (requiere 1 y 2)
     *   4. VendorCommands → diccionario de sintaxis (requiere 1 y 2)
     *   5. FeatureEquivalences → mapeo entre vendors (requiere 1 y 2)
     */
    public function run(): void
    {
        // ── Datos del sistema (Sprint 1) ─────────────────────────
        $this->call([
            VendorSeeder::class,
            FeatureSeeder::class,
            VendorFeatureSeeder::class,
            VendorCommandSeeder::class,
            FeatureEquivalenceSeeder::class,
        ]);

        // ── Diccionario de conocimiento (Sprint 3) ────────────────
        // Orden: OS versions → Reglas → Restricciones
        $this->call([
            VendorOsVersionSeeder::class,
            ConversionRuleSeeder::class,
            ConversionRestrictionSeeder::class,
        ]);

        // ── Usuario de desarrollo ─────────────────────────────────
        User::factory()->create([
            'name'  => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}
