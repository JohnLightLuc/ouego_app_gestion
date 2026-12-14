<?php

use App\Models\Loan;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('ouego:echeances', function () {
    $late = Loan::with('vehicle', 'payments')->get()
        ->filter(fn (Loan $loan) => $loan->statusFor(now()->format('Y-m')) === 'late');

    if ($late->isEmpty()) {
        $this->info('Aucune échéance bancaire en retard.');

        return;
    }

    foreach ($late as $loan) {
        $this->warn("{$loan->vehicle->plate} : mensualité de {$loan->monthly_amount} F en retard (contrat {$loan->contract_no}).");
    }
})->purpose('Liste les mensualités bancaires en retard pour le mois en cours');

// Contrôle quotidien des mensualités en retard (nécessite « php artisan schedule:run » dans le cron du serveur).
Schedule::command('ouego:echeances')->dailyAt('08:00');
