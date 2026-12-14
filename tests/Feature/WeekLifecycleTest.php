<?php

namespace Tests\Feature;

use App\Models\BudgetLine;
use App\Models\Driver;
use App\Models\Goods;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Week;
use App\Services\WeekService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Parcours complet d'une semaine budgétaire : préparation, validation, décaissement, saisie, clôture, report.
 */
class WeekLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $om;

    private User $dg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->om = User::factory()->create();
        $this->dg = User::factory()->dg()->create();
        $driver = Driver::create(['name' => 'Doumbia Adama', 'pay_mode' => 'appro']);
        Vehicle::create(['plate' => '3318 GH 01', 'type' => '10 roues', 'mode' => 'appro', 'driver_id' => $driver->id]);
        $d2 = Driver::create(['name' => 'Koffi Yao', 'pay_mode' => 'recette']);
        Vehicle::create(['plate' => '2451 KL 01', 'type' => '6 roues', 'mode' => 'recette', 'weekly_target' => 900000, 'driver_id' => $d2->id]);
        Goods::create(['label' => 'Gravier 15/25', 'unit' => 'tonne', 'fuel_category' => 'gravier']);
    }

    public function test_cycle_complet_et_report_des_reliquats(): void
    {
        $weeks = app(WeekService::class);
        $monday = CarbonImmutable::today()->startOfWeek()->subWeeks(2);

        $this->actingAs($this->om);
        $week = $weeks->createNext($this->om, $monday);
        $this->assertSame(1000000, $week->lines->firstWhere('category', 'maintenance')->planned_amount);
        $this->assertSame(1, $week->targets()->count());

        // Annexe : 2 courses de gravier (35 000 F de carburant chacune).
        $this->post("/annexe-approvisionnement/{$week->id}/courses", [
            'date' => $monday->toDateString(), 'vehicle_id' => Vehicle::where('plate', '3318 GH 01')->value('id'),
            'goods_id' => Goods::value('id'), 'quantity' => 20, 'est_fees' => 10000, 'count' => 2,
        ])->assertSessionHasNoErrors();
        $this->assertSame(90000, $week->fresh()->lines->firstWhere('category', 'appro')->planned_amount);

        $this->post("/budget/{$week->id}/soumettre")->assertSessionHasNoErrors();
        $this->assertSame('soumise', $week->fresh()->status);

        // Le DG valide tout, ajuste le bureau à 0.
        $this->actingAs($this->dg);
        foreach ($week->fresh()->lines as $line) {
            $this->post("/rubriques/{$line->id}/decision", ['decision' => 'validated'])->assertSessionHasNoErrors();
        }
        $this->post("/validation/{$week->id}/envoyer")->assertSessionHasNoErrors();
        $this->assertSame('validee', $week->fresh()->status);

        $summary = $weeks->summary($week->fresh());
        $this->assertSame(1090000, $summary['complement']);

        // Décaissement supérieur au reste : refusé.
        $this->post("/validation/{$week->id}/decaissements", ['amount' => 2000000, 'paid_on' => $monday->toDateString(), 'mode' => 'Virement'])
            ->assertSessionHasErrors('action');
        $this->post("/validation/{$week->id}/decaissements", ['amount' => 1090000, 'paid_on' => $monday->toDateString(), 'mode' => 'Virement'])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->om);
        $disbursement = $week->disbursements()->first();
        $this->post("/decaissements/{$disbursement->id}/confirmer")->assertSessionHasNoErrors();
        $this->assertSame('en_cours', $week->fresh()->status);

        // Saisie : une course réalisée avec carburant modifié sans motif → refusée, puis avec motif.
        $trips = Trip::where('week_id', $week->id)->get();
        $this->post("/courses/{$trips[0]->id}/realiser", ['fees' => [['label' => 'Péage', 'amount' => 2000]], 'fuel' => 40000])
            ->assertSessionHasErrors('action');
        $this->post("/courses/{$trips[0]->id}/realiser", ['fees' => [['label' => 'Péage', 'amount' => 2000]], 'fuel' => 40000, 'fuel_reason' => 'Détour'])
            ->assertSessionHasNoErrors();
        $this->post("/courses/{$trips[1]->id}/reporter", ['status' => 'postponed', 'status_reason' => 'Chantier fermé'])->assertSessionHasNoErrors();

        // Recettes : 6 jours de statut pour le camion recette.
        $vehicleId = Vehicle::where('plate', '2451 KL 01')->value('id');
        foreach ($week->days() as $day) {
            $this->post("/recettes/{$week->id}/jours", ['vehicle_id' => $vehicleId, 'date' => $day->toDateString(), 'status' => 'T', 'amount' => 140000])
                ->assertSessionHasNoErrors();
        }

        $this->post("/cloture/{$week->id}/preparer")->assertSessionHasNoErrors();
        $this->assertSame('en_cloture', $week->fresh()->status);

        $this->actingAs($this->dg);
        $this->post("/cloture/{$week->id}/valider")->assertSessionHasNoErrors();
        $closed = $week->fresh();
        $this->assertSame('cloturee', $closed->status);

        // Reliquat global = fonds (1 090 000) − dépenses (42 000) = 1 048 000, reporté sur la semaine suivante.
        $this->assertSame(1048000, $weeks->summary($closed)['global_reliquat']);
        $this->actingAs($this->om);
        $next = $weeks->createNext($this->om);
        $this->assertSame(1048000, $next->carryover_total);
        $this->assertSame(48000, $next->lines->firstWhere('category', 'appro')->carryover_amount);
    }

    public function test_une_meme_personne_ne_peut_pas_soumettre_et_valider(): void
    {
        $weeks = app(WeekService::class);
        $week = $weeks->createNext($this->dg, CarbonImmutable::today()->startOfWeek());
        $weeks->submit($week, $this->dg);

        $this->expectException(ValidationException::class);
        $weeks->decideLine($week->fresh()->lines->first(), 'validated', null, null, $this->dg);
    }

    public function test_rejet_avec_motif_obligatoire_et_retour_en_brouillon(): void
    {
        $weeks = app(WeekService::class);
        $week = $weeks->createNext($this->om, CarbonImmutable::today()->startOfWeek());
        $weeks->submit($week, $this->om);
        $line = $week->fresh()->lines->firstWhere('category', 'maintenance');

        try {
            $weeks->decideLine($line, 'rejected', null, '', $this->dg);
            $this->fail('Un rejet sans motif doit être refusé.');
        } catch (ValidationException) {
        }

        foreach ($week->fresh()->lines as $l) {
            $weeks->decideLine($l, $l->id === $line->id ? 'rejected' : 'validated', null, 'Trop élevé', $this->dg);
        }
        $weeks->finalizeDecision($week->fresh(), $this->dg);
        $this->assertSame('rejetee', $week->fresh()->status);

        $weeks->submit($week->fresh(), $this->om);
        $this->assertSame('pending', BudgetLine::find($line->id)->decision);
    }

    public function test_aucune_course_sur_un_vehicule_en_panne(): void
    {
        $weeks = app(WeekService::class);
        $this->actingAs($this->om);
        $week = $weeks->createNext($this->om, CarbonImmutable::today()->startOfWeek());
        $vehicle = Vehicle::where('plate', '3318 GH 01')->first();
        $vehicle->breakdowns()->create(['started_at' => $week->starts_on->setTime(7, 0), 'severity' => 'blocking', 'description' => 'Embrayage']);

        $this->post("/annexe-approvisionnement/{$week->id}/courses", [
            'date' => $week->starts_on->toDateString(), 'vehicle_id' => $vehicle->id, 'goods_id' => Goods::value('id'), 'quantity' => 20,
        ])->assertSessionHasErrors('action');
        $this->assertSame(0, Trip::count());
    }

    public function test_droits_par_profil(): void
    {
        $this->actingAs($this->om)->get('/validation')->assertForbidden();
        $this->actingAs($this->om)->get('/parametres')->assertForbidden();
        $this->actingAs($this->om)->get('/financement')->assertForbidden();

        $limited = User::factory()->create(['modules' => ['bilans']]);
        $this->actingAs($limited)->get('/journee')->assertForbidden();

        $this->get('/')->assertStatus(403);
        auth()->logout();
        $this->get('/budget')->assertRedirect('/connexion');
    }

    public function test_les_modifications_sont_journalisees(): void
    {
        $this->actingAs($this->om);
        Week::query()->delete();
        app(WeekService::class)->createNext($this->om, CarbonImmutable::today()->startOfWeek());
        $this->assertDatabaseHas('audit_logs', ['action' => 'created', 'subject_type' => 'Week', 'user_id' => $this->om->id]);
    }
}
