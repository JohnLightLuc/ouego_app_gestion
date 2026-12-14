<?php

namespace Database\Seeders;

use App\Domain\AllowanceRule;
use App\Domain\LoanSchedule;
use App\Models\Breakdown;
use App\Models\BudgetLine;
use App\Models\Goods;
use App\Models\Holiday;
use App\Models\Loan;
use App\Models\Quarry;
use App\Models\RouteTemplate;
use App\Models\Site;
use App\Models\SupplyAllowance;
use App\Models\Trip;
use App\Models\TruckDay;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Week;
use App\Services\Settings;
use App\Services\WeekService;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Historique de démonstration : 12 semaines clôturées, la semaine en cours, la semaine suivante en préparation,
 * et les financements bancaires des véhicules. Tout est calculé par rapport à la date du jour.
 */
class DemoSeeder extends Seeder
{
    private WeekService $weeks;

    private User $om;

    private User $dg;

    private CarbonImmutable $today;

    private array $templates = [];

    private array $holidays = [];

    public function run(): void
    {
        mt_srand(47);
        $this->weeks = app(WeekService::class);
        $this->om = User::where('role', 'om')->whereNull('modules')->firstOrFail();
        $this->dg = User::where('role', 'dg')->firstOrFail();
        $this->today = CarbonImmutable::today();
        $this->holidays = Holiday::pluck('date')->map(fn ($d) => $d->toDateString())->all();
        $this->buildTemplates();

        $currentMonday = $this->today->startOfWeek(CarbonInterface::MONDAY);
        $first = $currentMonday->subWeeks(12);

        for ($i = 0; $i < 12; $i++) {
            // Les dix premières semaines sans journal d'audit, pour garder un journal lisible.
            $run = fn () => $this->pastWeek($first->addWeeks($i));
            $i < 10 ? Audit::withoutAuditing($run) : $run();
        }
        $this->currentWeek($currentMonday);
        $this->nextWeek();
        Audit::withoutAuditing(fn () => $this->loans());
        Auth::logout();
    }

    // ----------------------------------------------------------------- semaines

    private function pastWeek(CarbonImmutable $monday): void
    {
        $week = $this->prepare($monday);
        $this->validateAndDisburse($week, [1.0]);

        $this->breakdowns($week);
        foreach ($week->days() as $day) {
            $this->realizeDay($week, $day, 1.0);
            $this->truckDays($week, $day, 1.0);
        }
        $this->spend($week, 1.0);

        $this->as($this->om);
        $week = $week->fresh(); // statut avancé par validateAndDisburse() sur d'autres instances
        $this->weeks->prepareClosing($week, $this->om, $this->today);
        $this->as($this->dg);
        $summary = $this->weeks->summary($week);
        $deficit = collect($summary['lines'])->firstWhere(fn ($l) => $l['reliquat'] < 0);
        $this->weeks->close($week->fresh(), $deficit ? 'Dépassement « '.$deficit['label'].' » couvert par le complément de la semaine suivante.' : null, $this->dg);
    }

    private function currentWeek(CarbonImmutable $monday): void
    {
        $week = $this->prepare($monday);
        $this->validateAndDisburse($week, [0.6, 0.25], 0.15);

        // Panne en cours sur 6690 MN 01 depuis la veille : ses courses à venir sont à réaffecter.
        $this->as($this->om);
        $start = $this->today->subDay()->max($monday);
        Breakdown::create([
            'vehicle_id' => $this->vehicle('6690 MN 01')->id, 'started_at' => $start->setTime(7, 40), 'severity' => 'blocking',
            'description' => 'Embrayage qui patine', 'garage' => 'Garage Koné & Fils, Yopougon', 'created_by' => $this->om->id,
        ]);
        $this->vehicle('6690 MN 01')->update(['status' => 'broken']);

        foreach ($week->days() as $day) {
            if ($day->greaterThan($this->today)) {
                break;
            }
            $share = $day->isSameDay($this->today) ? 0.5 : 1.0;
            $this->realizeDay($week, $day, $share);
            $this->truckDays($week, $day, $day->isSameDay($this->today) ? 0.75 : 1.0);
        }
        $elapsed = min(6, (int) $monday->diffInDays($this->today) + 1);
        $this->spend($week, $elapsed / 6, withMissingReceipt: true);

        $this->as($this->om);
        $this->weeks->proposeLine($week->fresh(), 'Assurance flotte', 450000, true, $this->om);
    }

    private function nextWeek(): void
    {
        $this->as($this->om);
        $last = Week::orderByDesc('starts_on')->first();
        $week = $this->weeks->createNext($this->om, $last->starts_on->addWeek());
        $this->planTrips($week);
        $this->officeNeeds($week, extra: true);
        $week->lines()->where('category', 'ouedam')->update(['planned_amount' => 1200000]);
        $week->lines()->where('category', 'autre')->update(['planned_amount' => 250000]);
        $this->weeks->syncAnnexes($week);
    }

    private function prepare(CarbonImmutable $monday): Week
    {
        $this->as($this->om);
        $week = $this->weeks->createNext($this->om, $monday);
        $this->planTrips($week);
        $this->officeNeeds($week);
        $week->lines()->where('category', 'ouedam')->update(['planned_amount' => [1500000, 1200000, 1500000][mt_rand(0, 2)]]);
        $week->lines()->where('category', 'autre')->update(['planned_amount' => 250000]);
        $week->update(['supply_misc_amount' => 150000]);
        $this->weeks->submit($week->fresh(), $this->om);

        return $week->fresh();
    }

    /** @param  float[]  $parts  parts du complément décaissées et confirmées */
    private function validateAndDisburse(Week $week, array $parts, float $pending = 0): void
    {
        $this->as($this->dg);
        foreach ($week->lines as $line) {
            if ($line->category === 'bureau' && mt_rand(0, 3) === 0 && $line->planned_amount > 40000) {
                $this->weeks->decideLine($line, 'adjusted', $line->planned_amount - 25000, 'Cartouches d’encre reportées à la semaine suivante', $this->dg);
            } else {
                $this->weeks->decideLine($line, 'validated', null, null, $this->dg);
            }
        }
        $this->weeks->finalizeDecision($week->fresh(), $this->dg);
        $complement = $this->weeks->summary($week->fresh())['complement'];
        if ($complement === 0) {
            return;
        }
        $modes = ['Virement', 'Mobile money', 'Espèces'];
        $paidOn = $week->starts_on->subDays(2);
        foreach ($parts as $k => $share) {
            $amount = $k === array_key_last($parts) && $pending === 0.0 ? $this->weeks->summary($week->fresh())['remaining_to_disburse'] : (int) round($complement * $share, -3);
            $d = $this->weeks->disburse($week->fresh(), $amount, $paidOn->addDays($k * 3)->toDateString(), $modes[$k % 3], ($k % 3 === 0 ? 'VIR-' : 'MM-').mt_rand(100000, 999999), $this->dg);
            $this->as($this->om);
            $this->weeks->confirmReceipt($d, $this->om);
            $this->as($this->dg);
        }
    }

    // ----------------------------------------------------------------- courses

    private function buildTemplates(): void
    {
        $q = fn ($name) => Quarry::where('name', $name)->value('id');
        $s = fn ($name) => Site::where('name', $name)->value('id');
        $g = fn ($label) => Goods::where('label', $label)->first();
        foreach ([
            ['Carrière de Songon', 'Résidence Riviera 3', 'Gravier 15/25', 20],
            ['Carrière de Songon', 'Résidence Riviera 3', 'Gravier 5/15', 20],
            ['Carrière de Songon', 'Chantier OUEDAM 4', 'Gravier 15/25', 20],
            ['Carrière de Bingerville', 'Villa Cocody Angré', 'Sable lavé', 15],
            ['Carrière de Bingerville', 'Résidence Riviera 3', 'Sable fin', 12],
            ['Dépôt cimenterie Vridi', 'Immeuble Plateau', 'Ciment', 200],
            ['Dépôt fer Yopougon', 'Immeuble Plateau', 'Fer', 120],
        ] as [$quarry, $site, $goods, $qty]) {
            $route = RouteTemplate::where('quarry_id', $q($quarry))->where('site_id', $s($site))->first();
            $this->templates[] = ['quarry_id' => $q($quarry), 'site_id' => $s($site), 'goods' => $g($goods), 'quantity' => $qty, 'fees' => $route?->fees ?? []];
        }
    }

    private function planTrips(Week $week): void
    {
        $appro = [$this->vehicle('3318 GH 01'), $this->vehicle('6690 MN 01')];
        $affected = [$this->vehicle('7782 EF 01'), $this->vehicle('5523 BC 01')];
        $hours = ['07:30', '09:15', '11:00', '13:30', '15:15'];

        foreach ($week->days() as $i => $day) {
            if (in_array($day->toDateString(), $this->holidays, true)) {
                continue;
            }
            $plan = [];
            foreach ($appro as $v) {
                $plan[] = [$v, mt_rand(2, 4)];
            }
            if (mt_rand(0, 2) === 0) {
                $plan[] = [$affected[$i % 2], mt_rand(1, 3)];
            }
            foreach ($plan as [$vehicle, $count]) {
                $vehicle->load('breakdowns');
                if (! $vehicle->isAvailableOn($day)) {
                    continue;
                }
                for ($k = 0; $k < $count; $k++) {
                    $t = $this->templates[mt_rand(0, count($this->templates) - 1)];
                    Trip::create([
                        'week_id' => $week->id, 'date' => $day, 'time' => $hours[$k] ?? null,
                        'vehicle_id' => $vehicle->id, 'driver_id' => $vehicle->driver_id,
                        'quarry_id' => $t['quarry_id'], 'site_id' => $t['site_id'], 'goods_id' => $t['goods']->id, 'quantity' => $t['quantity'],
                        'planned' => true, 'status' => 'planned',
                        'est_fees' => array_sum(array_column($t['fees'], 'amount')),
                        'est_fuel' => Settings::fuelFor($t['goods']->fuel_category, $day),
                        'created_by' => $this->om->id,
                    ]);
                }
            }
        }
    }

    private function realizeDay(Week $week, CarbonImmutable $day, float $share): void
    {
        $this->as($this->om);
        $trips = Trip::with('vehicle.breakdowns', 'goods')->where('week_id', $week->id)->whereDate('date', $day->toDateString())
            ->where('status', 'planned')->orderBy('time')->get();
        $limit = (int) ceil($trips->count() * $share);

        foreach ($trips->take($limit) as $trip) {
            if (! $trip->vehicle->isAvailableOn($day)) {
                // Journée passée : la course n'a pas pu être faite. Jour en cours : elle reste « à réaffecter ».
                if ($share >= 1.0) {
                    $trip->update(['status' => 'postponed', 'status_reason' => 'Véhicule en panne']);
                }

                continue;
            }
            if (mt_rand(1, 20) === 1) {
                $trip->update(['status' => 'postponed', 'status_reason' => 'Chantier fermé, livraison décalée']);

                continue;
            }
            $template = collect($this->templates)->first(fn ($t) => $t['quarry_id'] === $trip->quarry_id && $t['site_id'] === $trip->site_id);
            $fees = $template['fees'] ?? [];
            if (mt_rand(1, 6) === 1) {
                $fees[] = ['label' => 'Chargement', 'amount' => 5000];
            }
            $std = $trip->est_fuel;
            $fuel = mt_rand(1, 10) === 1 ? $std + 4000 : $std;
            $trip->update([
                'status' => 'done', 'done_at' => $day->setTime(18, 0), 'fees' => $fees, 'fuel' => $fuel,
                'fuel_reason' => $fuel !== $std ? 'Accès chantier, détour imposé' : null,
                'quantity_delivered' => $trip->quantity, 'delivery_note' => (string) mt_rand(4000, 9999),
            ]);
        }

        // Forfaits des chauffeurs « recette » affectés à l'approvisionnement.
        if ($share >= 1.0) {
            $groups = Trip::with('vehicle')->where('week_id', $week->id)->whereDate('date', $day->toDateString())->where('status', 'done')->get()
                ->filter(fn ($t) => $t->vehicle->mode === 'recette')->groupBy('driver_id');
            foreach ($groups as $driverId => $group) {
                $rule = AllowanceRule::propose($group->count(), Settings::get('allowance_threshold', $day), Settings::get('allowance_full', $day), Settings::get('allowance_half', $day));
                SupplyAllowance::create([
                    'week_id' => $week->id, 'date' => $day, 'driver_id' => $driverId, 'vehicle_id' => $group->first()->vehicle_id,
                    'trips_count' => $group->count(), 'kind' => $rule['kind'], 'amount' => $rule['amount'], 'created_by' => $this->om->id,
                ]);
            }
        }
    }

    // ----------------------------------------------------------------- recettes

    private function breakdowns(Week $week): void
    {
        if (mt_rand(0, 9) < 4) {
            $candidates = Vehicle::where('mode', 'recette')->whereNull('archived_at')->orderBy('id')->get();
            $vehicle = $candidates[mt_rand(0, $candidates->count() - 1)];
            $start = $week->starts_on->addDays(mt_rand(0, 4));
            Breakdown::create([
                'vehicle_id' => $vehicle->id, 'started_at' => $start->setTime(6, 30), 'ended_at' => $start->addDays(mt_rand(0, 1))->setTime(17, 0),
                'severity' => 'blocking', 'description' => ['Alternateur hors service', 'Crevaison et jante', 'Fuite hydraulique benne', 'Plaquettes de frein'][mt_rand(0, 3)],
                'garage' => 'Garage Koné & Fils, Yopougon', 'created_by' => $this->om->id,
            ]);
        }
    }

    private function truckDays(Week $week, CarbonImmutable $day, float $share): void
    {
        $this->as($this->om);
        $targets = $week->targets()->with('vehicle.breakdowns')->get();
        $limit = (int) round($targets->count() * $share);
        $tripVehicles = Trip::where('week_id', $week->id)->whereDate('date', $day->toDateString())->whereIn('status', ['planned', 'done'])->pluck('vehicle_id')->unique()->all();
        $clients = ['SOCOBAT', 'BTP Ivoire Construct'];

        foreach ($targets->take($limit) as $target) {
            $vehicle = $target->vehicle;
            $daily = (int) round($target->expected_amount / 6);
            [$status, $amount] = match (true) {
                in_array($day->toDateString(), $this->holidays, true) => ['F', 0],
                ! $vehicle->isAvailableOn($day) => ['P', mt_rand(0, 2) === 0 ? (int) round($daily / 2, -3) : 0],
                in_array($vehicle->id, $tripVehicles, true) => ['A', 0],
                mt_rand(1, 12) === 1 => ['D', (int) round($daily / 2, -3)],
                default => ['T', [$daily, $daily, $daily, $daily - 10000, $daily - 30000, $daily - 50000][mt_rand(0, 5)]],
            };
            TruckDay::create([
                'week_id' => $week->id, 'vehicle_id' => $vehicle->id, 'driver_id' => $vehicle->driver_id, 'date' => $day,
                'status' => $status, 'amount' => $amount, 'payment_mode' => in_array($status, ['A', 'F'], true) ? null : (mt_rand(0, 3) ? 'Espèces' : 'Mobile money'),
                'client_id' => $status === 'A' ? \App\Models\Client::where('name', $clients[mt_rand(0, 1)])->value('id') : null,
                'created_by' => $this->om->id,
            ]);
        }
    }

    // ----------------------------------------------------------------- dépenses

    private function officeNeeds(Week $week, bool $extra = false): void
    {
        foreach ([
            ['Fournitures de bureau', 'Fournitures', 4, 12500, 'normale'],
            ['Recharges internet et téléphone', 'Communication', 1, 85000, 'haute'],
            ['Carburant véhicule de liaison', 'Transport', 1, 60000, 'haute'],
            ['Eau et collations', 'Divers', 1, 40000, 'normale'],
            ['Entretien et nettoyage', 'Entretien', 1, 35000, 'normale'],
            ['Petites dépenses', 'Divers', 1, 35000, 'basse'],
        ] as [$label, $cat, $qty, $price, $prio]) {
            $week->officeNeeds()->create(['label' => $label, 'category' => $cat, 'quantity' => $qty, 'unit_price' => $price, 'priority' => $prio]);
        }
        if ($extra) {
            $week->officeNeeds()->create(['label' => 'Cartouches d’encre', 'category' => 'Fournitures', 'quantity' => 1, 'unit_price' => 25000, 'priority' => 'haute']);
        }
    }

    private function spend(Week $week, float $progress, bool $withMissingReceipt = false): void
    {
        $this->as($this->om);
        $week = $week->fresh('lines');
        $line = fn ($cat) => $week->lines->firstWhere('category', $cat);
        $days = array_values(array_filter($week->days(), fn ($d) => $d->lessThanOrEqualTo($this->today)));
        $pick = fn () => $days[mt_rand(0, count($days) - 1)];

        // Bureau : une dépense par besoin, avec justificatif.
        foreach ($week->officeNeeds as $k => $need) {
            if ($k / max(1, $week->officeNeeds->count()) >= $progress) {
                break;
            }
            $week->expenses()->create([
                'budget_line_id' => $line('bureau')->id, 'office_need_id' => $need->id, 'date' => $pick(), 'label' => $need->label,
                'amount' => (int) round($need->amount() * mt_rand(70, 105) / 100, -2), 'receipt_path' => 'justificatifs/demo.pdf', 'created_by' => $this->om->id,
            ]);
        }
        if ($withMissingReceipt) {
            $week->expenses()->create([
                'budget_line_id' => $line('bureau')->id, 'date' => end($days), 'label' => 'Recharge téléphone chauffeurs',
                'amount' => 5000, 'created_by' => $this->om->id,
            ]);
        }

        // Chantier OUEDAM 4 et autre budget.
        $ouedam = $line('ouedam')->validatedOrZero();
        foreach ([['Main-d’œuvre maçonnerie', 0.45], ['Achat de fers à béton', 0.4]] as [$label, $share]) {
            if ($share > $progress) {
                continue;
            }
            $week->expenses()->create([
                'budget_line_id' => $line('ouedam')->id, 'date' => $pick(), 'label' => $label.' · OUEDAM 4',
                'amount' => (int) round($ouedam * $share * mt_rand(90, 110) / 100, -3), 'receipt_path' => 'justificatifs/demo.pdf', 'created_by' => $this->om->id,
            ]);
        }
        $week->expenses()->create([
            'budget_line_id' => $line('autre')->id, 'date' => $pick(), 'label' => 'Frais administratifs (timbres, légalisations)',
            'amount' => (int) round(mt_rand(50, 210) * 1000 * $progress, -3) ?: 25000, 'receipt_path' => 'justificatifs/demo.pdf', 'created_by' => $this->om->id,
        ]);

        // Maintenance : interventions de la semaine.
        $parts = [['Vidange et filtres', 'service', 85000, 15000], ['Kit embrayage', 'repair', 410000, 70000], ['Pneus avant (×2)', 'service', 140000, 20000],
            ['Alternateur', 'repair', 320000, 60000], ['Plaquettes et disques', 'repair', 230000, 45000], ['Flexible hydraulique benne', 'repair', 95000, 25000]];
        $count = max(1, (int) round(mt_rand(2, 4) * $progress));
        $fleet = Vehicle::whereNull('archived_at')->orderBy('id')->pluck('id')->all();
        for ($k = 0; $k < $count; $k++) {
            [$label, $type, $pp, $mo] = $parts[mt_rand(0, count($parts) - 1)];
            $week->interventions()->create([
                'vehicle_id' => $fleet[mt_rand(0, count($fleet) - 1)], 'date' => $pick(), 'type' => $type,
                'parts_label' => $label, 'parts_amount' => $pp, 'labor_amount' => $mo,
                'provider' => ['Garage Koné & Fils', 'Auto Service Yop', 'Pneus Service Abobo'][mt_rand(0, 2)], 'created_by' => $this->om->id,
            ]);
        }
    }

    // ----------------------------------------------------------------- banque

    private function loans(): void
    {
        $month = LoanSchedule::index($this->today->format('Y-m'));
        foreach ([
            ['3318 GH 01', 'VF-2025-0112', 42000000, 1050000, 48, 23, 10, true],
            ['6690 MN 01', 'VF-2025-0486', 42000000, 1050000, 48, 18, 10, false],
            ['2451 KL 01', 'VF-2024-0207', 24000000, 700000, 36, 33, 5, true],
            ['5523 BC 01', 'VF-2025-0731', 24000000, 700000, 36, 15, 15, null],
            ['4410 CD 01', 'VF-2023-0034', 40000000, 1000000, 48, 47, 10, true],
            ['1196 GH 01', 'VF-2026-0318', 45000000, 1150000, 48, 8, 20, null],
            ['7782 EF 01', 'VF-2026-0095', 45000000, 1150000, 48, 10, 20, null],
            ['3054 JK 01', 'VF-2024-0560', 60000000, 1500000, 48, 29, 5, true],
            ['9120 LM 01', 'VF-2024-0905', 60000000, 1500000, 48, 25, 5, true],
            ['0712 PQ 01', 'VF-2021-0044', 18000000, 600000, 36, 36, 5, false],
        ] as [$plate, $contract, $financed, $monthly, $months, $paidBefore, $day, $paidThisMonth]) {
            $settledLongAgo = $plate === '0712 PQ 01';
            $first = $settledLongAgo ? $month - 54 : $month - $paidBefore;
            $loan = Loan::create([
                'vehicle_id' => Vehicle::where('plate', $plate)->value('id'), 'bank' => 'Banque partenaire', 'contract_no' => $contract,
                'financed_amount' => $financed, 'monthly_amount' => $monthly, 'months' => $months,
                'first_period' => LoanSchedule::period($first), 'due_day' => $day,
            ]);
            $count = $settledLongAgo ? $months : $paidBefore;
            for ($i = 0; $i < $count; $i++) {
                $this->payLoan($loan, $first + $i);
            }
            // Mois en cours : payé si l'échéance est passée (sauf 6690 MN 01, laissé en retard pour la démonstration).
            if (! $settledLongAgo && $paidBefore < $months && $paidThisMonth !== false && $this->today->day >= $day) {
                $this->payLoan($loan, $month);
            }
        }
    }

    private function payLoan(Loan $loan, int $index): void
    {
        $period = LoanSchedule::period($index);
        $auto = $loan->due_day <= 5;
        $loan->payments()->create([
            'period' => $period, 'paid_on' => $period.'-'.sprintf('%02d', max(1, $loan->due_day - 1)), 'amount' => $loan->monthly_amount,
            'mode' => $auto ? 'Prélèvement automatique' : 'Virement', 'reference' => ($auto ? 'PRL-' : 'VIR-').(700000 + $index * 7 + $loan->id),
            'created_by' => $this->dg->id,
        ]);
    }

    // ----------------------------------------------------------------- outils

    private function vehicle(string $plate): Vehicle
    {
        return Vehicle::with('breakdowns')->where('plate', $plate)->firstOrFail();
    }

    private function as(User $user): void
    {
        Auth::setUser($user);
    }
}
