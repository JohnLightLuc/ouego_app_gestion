<?php

namespace Database\Seeders;

use App\Support\Audit;

/**
 * Démarrage à vide pour une saisie réelle : comptes, marchandises, types de frais et jours fériés.
 * Flotte, clients, carrières et chantiers se saisissent dans Référentiels.
 * `php artisan migrate:fresh --seeder=StarterSeeder`
 */
class StarterSeeder extends ReferenceSeeder
{
    public function run(): void
    {
        Audit::withoutAuditing(function () {
            $this->users();
            $this->catalog();
            $this->holidays();
        });
    }
}
