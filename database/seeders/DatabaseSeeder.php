<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * `php artisan migrate --seed` : référentiels + comptes + historique de démonstration.
     * En production, n'exécutez que ReferenceSeeder : `php artisan db:seed --class=ReferenceSeeder`.
     */
    public function run(): void
    {
        $this->call([ReferenceSeeder::class, DemoSeeder::class]);
    }
}
