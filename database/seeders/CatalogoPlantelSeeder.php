<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class CatalogoPlantelSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CatalogoNuevaEscuelaSeeder::class);
    }
}
