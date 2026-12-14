<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Loan;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RevenueService;
use App\Services\WeekService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoanAndRevenueTest extends TestCase
{
    use RefreshDatabase;

    public function test_versement_bancaire_reduit_le_reste_a_payer(): void
    {
        $dg = User::factory()->dg()->create();
        $vehicle = Vehicle::create(['plate' => '6690 MN 01', 'type' => '10 roues', 'mode' => 'appro']);
        $period = CarbonImmutable::today()->format('Y-m');

        $this->actingAs($dg)->post('/financement', [
            'vehicle_id' => $vehicle->id, 'bank' => 'Banque partenaire', 'contract_no' => 'VF-TEST-1',
            'financed_amount' => 2000000, 'monthly_amount' => 1050000, 'months' => 2, 'first_period' => $period, 'due_day' => 10,
        ])->assertSessionHasNoErrors();
        $loan = Loan::firstOrFail();
        $this->assertSame(2100000, $loan->remaining());

        $this->post("/financement/{$loan->id}/versements", ['period' => $period, 'paid_on' => now()->toDateString(), 'mode' => 'Virement'])
            ->assertSessionHasErrors('reference');
        $this->post("/financement/{$loan->id}/versements", ['period' => $period, 'paid_on' => now()->toDateString(), 'mode' => 'Virement', 'reference' => 'VIR-1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1050000, $loan->fresh('payments')->remaining());

        // Double versement de la même période : refusé.
        $this->post("/financement/{$loan->id}/versements", ['period' => $period, 'paid_on' => now()->toDateString(), 'mode' => 'Virement', 'reference' => 'VIR-2'])
            ->assertSessionHasErrors('action');
    }

    public function test_objectif_ajuste_de_la_grille_des_recettes(): void
    {
        $om = User::factory()->create();
        $driver = Driver::create(['name' => 'Traoré Seydou', 'pay_mode' => 'recette']);
        $vehicle = Vehicle::create(['plate' => '4410 CD 01', 'type' => '10 roues', 'mode' => 'recette', 'weekly_target' => 900000, 'driver_id' => $driver->id]);
        $week = app(WeekService::class)->createNext($om, CarbonImmutable::today()->startOfWeek()->subWeek());

        $this->actingAs($om);
        foreach (['P', 'P', 'T', 'T'] as $i => $status) {
            $this->post("/recettes/{$week->id}/jours", [
                'vehicle_id' => $vehicle->id, 'date' => $week->starts_on->addDays($i)->toDateString(),
                'status' => $status, 'amount' => $status === 'T' ? 150000 : 0,
            ])->assertSessionHasNoErrors();
        }

        $row = app(RevenueService::class)->grid($week)['rows'][0];
        $this->assertSame(600000, $row['adjusted']);
        $this->assertSame(300000, $row['realized']);
        $this->assertSame(50.0, $row['rate']);
        $this->assertSame(-300000, $row['balance']);
    }
}
