<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RevenueService;
use App\Services\WeekService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RentalVehicleTest extends TestCase
{
    use RefreshDatabase;

    private function vehiclePayload(array $overrides = []): array
    {
        return $overrides + ['plate' => '1234 AB 01', 'type' => '10 roues', 'status' => 'available'];
    }

    public function test_un_vehicule_en_location_exige_un_client_et_un_montant_journalier(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/referentiels/vehicles', $this->vehiclePayload(['mode' => 'location']))
            ->assertSessionHasErrors(['rental_client_id', 'rental_daily_rate']);
    }

    public function test_le_contrat_de_location_est_efface_hors_mode_location(): void
    {
        $this->actingAs(User::factory()->create());
        $client = Client::create(['name' => 'SOCOBAT', 'type' => 'entreprise']);

        $this->post('/referentiels/vehicles', $this->vehiclePayload(['mode' => 'recette', 'rental_client_id' => $client->id, 'rental_daily_rate' => 80000]))
            ->assertSessionHasNoErrors();

        $vehicle = Vehicle::firstOrFail();
        $this->assertNull($vehicle->rental_client_id);
        $this->assertNull($vehicle->rental_daily_rate);
    }

    public function test_la_semaine_attend_six_jours_de_location_au_tarif_du_contrat(): void
    {
        $om = User::factory()->create();
        $client = Client::create(['name' => 'SOCOBAT', 'type' => 'entreprise']);
        $vehicle = Vehicle::create(['plate' => '9120 LM 01', 'type' => '12 roues', 'mode' => 'location', 'rental_client_id' => $client->id, 'rental_daily_rate' => 85000]);
        $week = app(WeekService::class)->createNext($om, CarbonImmutable::today()->startOfWeek()->subWeek());

        $this->assertSame(510000, (int) $week->targets()->where('vehicle_id', $vehicle->id)->value('expected_amount'));

        $row = app(RevenueService::class)->grid($week)['rows'][0];
        $this->assertSame('location', $row['mode']);
        $this->assertSame(85000, $row['rental_daily_rate']);
        $this->assertSame($client->id, $row['rental_client_id']);
        $this->assertSame('SOCOBAT', $row['rental_client']);
    }

    public function test_un_nouveau_contrat_met_a_jour_l_attendu_des_semaines_ouvertes(): void
    {
        $om = User::factory()->create();
        $client = Client::create(['name' => 'SOCOBAT', 'type' => 'entreprise']);
        $week = app(WeekService::class)->createNext($om, CarbonImmutable::today()->startOfWeek());

        $this->actingAs($om)->post('/referentiels/vehicles', $this->vehiclePayload(['mode' => 'location', 'rental_client_id' => $client->id, 'rental_daily_rate' => 70000]))
            ->assertSessionHasNoErrors();
        $vehicle = Vehicle::firstOrFail();
        $this->assertSame(420000, (int) $week->targets()->where('vehicle_id', $vehicle->id)->value('expected_amount'));

        $this->patch("/referentiels/vehicles/{$vehicle->id}", $this->vehiclePayload(['mode' => 'location', 'rental_client_id' => $client->id, 'rental_daily_rate' => 90000]))
            ->assertSessionHasNoErrors();
        $this->assertSame(540000, (int) $week->targets()->where('vehicle_id', $vehicle->id)->value('expected_amount'));
    }

    public function test_une_panne_en_location_ne_compte_pas_dans_l_attendu(): void
    {
        $om = User::factory()->create();
        $client = Client::create(['name' => 'SOCOBAT', 'type' => 'entreprise']);
        $rental = Vehicle::create(['plate' => '9120 LM 01', 'type' => '12 roues', 'mode' => 'location', 'rental_client_id' => $client->id, 'rental_daily_rate' => 85000]);
        $own = Vehicle::create(['plate' => '4410 CD 01', 'type' => '10 roues', 'mode' => 'recette', 'weekly_target' => 600000]);
        $week = app(WeekService::class)->createNext($om, CarbonImmutable::today()->startOfWeek()->subWeek());

        $this->actingAs($om);
        foreach ([$rental, $own] as $vehicle) {
            foreach (['T', 'P'] as $i => $status) {
                $this->post("/recettes/{$week->id}/jours", [
                    'vehicle_id' => $vehicle->id, 'date' => $week->starts_on->addDays($i)->toDateString(),
                    'status' => $status, 'amount' => $status === 'T' ? 85000 : 0,
                ])->assertSessionHasNoErrors();
            }
        }

        $rows = collect(app(RevenueService::class)->grid($week)['rows'])->keyBy('vehicle_id');
        $this->assertSame(85000, $rows[$rental->id]['adjusted']);
        $this->assertSame(0.0, $rows[$rental->id]['coefficients']['P']);
        $this->assertSame(200000, $rows[$own->id]['adjusted']);
    }
}
