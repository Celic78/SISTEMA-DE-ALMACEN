<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Backwards-compatible alias for the old demo seeder. It now delegates to the
 * institution's authoritative catalog and never creates fictitious classroom stock.
 */
class InventarioAulasDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('local', 'testing')) {
            $this->call(CatalogoNuevaEscuelaSeeder::class);
        }
    }
}
