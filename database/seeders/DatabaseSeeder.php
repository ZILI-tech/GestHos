<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Données de référence (blocs, comptes, pharmacie) puis jeu de démonstration.
     * Lancer sans démo : php artisan db:seed --class=BlocSeeder etc.
     */
    public function run(): void
    {
        $this->call([
            BlocSeeder::class,
            CimCodeSeeder::class,
            UserSeeder::class,
            MedicamentSeeder::class,
            DemoSeeder::class,
            PaieDemoSeeder::class,
        ]);
    }
}
