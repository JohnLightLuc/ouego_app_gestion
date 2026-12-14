<?php

namespace App\Http\Controllers;

use App\Domain\AllowanceRule;
use App\Domain\TripCost;
use App\Models\BudgetLine;
use App\Models\Driver;
use App\Models\Expense;
use App\Models\FeeType;
use App\Models\Goods;
use App\Models\OfficeNeed;
use App\Models\Quarry;
use App\Models\Site;
use App\Models\SupplyAllowance;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Models\Week;
use App\Services\Settings;
use App\Services\WeekService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Saisie quotidienne : courses réalisées, forfaits, dépenses diverses, solde du jour (GC-F07). */
class DayController extends Controller
{
    public function show(Request $request, WeekService $weeks)
    {
        $week = $this->week($request);
        if (! $week) {
            return Inertia::render('Day', ['week' => null]);
        }
        $today = CarbonImmutable::today();
        $date = $request->filled('date') ? CarbonImmutable::parse($request->query('date')) : ($week->contains($today) ? $today : $week->starts_on);
        if (! $week->contains($date)) {
            $date = $week->starts_on;
        }
        $day = $date->toDateString();

        $trips = Trip::with('vehicle.breakdowns', 'driver', 'goods', 'quarry', 'site.client')->where('week_id', $week->id)
            ->whereDate('date', $day)->orderBy('time')->orderBy('id')->get();
        $threshold = (float) Settings::get('trip_overrun_pct', $date);

        $summary = $weeks->summary($week);
        $approLine = $week->lines->firstWhere('category', 'appro');
        $spentToday = Trip::where('week_id', $week->id)->whereDate('date', $day)->where('status', 'done')->get()->sum(fn ($t) => $t->actualCost())
            + (int) Expense::where('week_id', $week->id)->whereDate('date', $day)->sum('amount')
            + (int) SupplyAllowance::where('week_id', $week->id)->whereDate('date', $day)->sum('amount');

        // Forfaits des chauffeurs « recette » affectés à l'approvisionnement ce jour-là.
        $existing = SupplyAllowance::where('week_id', $week->id)->whereDate('date', $day)->get()->keyBy('driver_id');
        $allowances = $trips->filter(fn ($t) => $t->vehicle->mode === 'recette' && $t->driver_id && in_array($t->status, ['planned', 'done'], true))
            ->groupBy('driver_id')->map(function ($group) use ($existing, $date) {
                $rule = AllowanceRule::propose($group->count(), Settings::get('allowance_threshold', $date), Settings::get('allowance_full', $date), Settings::get('allowance_half', $date));
                $record = $existing[$group->first()->driver_id] ?? null;

                return [
                    'driver_id' => $group->first()->driver_id, 'driver' => $group->first()->driver->name, 'vehicle' => $group->first()->vehicle->plate,
                    'trips' => $group->count(), 'proposed_kind' => $rule['kind'], 'proposed_amount' => $rule['amount'],
                    'record' => $record ? ['id' => $record->id, 'kind' => $record->kind, 'amount' => $record->amount] : null,
                ];
            })->values();

        $vehicles = Vehicle::with('driver', 'breakdowns')->active()->where('status', '!=', 'out_of_service')->orderBy('plate')->get();

        return Inertia::render('Day', [
            'week' => $week->toOption() + ['spendable' => $week->isSpendable()],
            'date' => $day,
            'days' => array_map(fn ($d) => [
                'date' => $d->toDateString(), 'label' => ucfirst($d->isoFormat('ddd D')),
                'count' => Trip::where('week_id', $week->id)->whereDate('date', $d->toDateString())->count(),
                'today' => $d->isSameDay($today),
            ], $week->days()),
            'trips' => $trips->map(function (Trip $t) use ($threshold) {
                $actual = $t->actualCost();
                $std = Settings::fuelFor($t->goods->fuel_category, $t->date);

                return [
                    'id' => $t->id, 'time' => $t->time, 'status' => $t->status, 'status_label' => Trip::STATUSES[$t->status], 'planned' => $t->planned,
                    'vehicle_id' => $t->vehicle_id, 'plate' => $t->vehicle->plate, 'driver' => $t->driver?->name, 'vehicle_mode' => $t->vehicle->mode,
                    'quarry' => $t->quarry?->name, 'site' => $t->site?->name, 'client' => $t->site?->client?->name,
                    'goods' => $t->goods->label, 'category' => $t->goods->fuel_category, 'unit' => $t->goods->unit,
                    'quantity' => $t->quantity, 'quantity_delivered' => $t->quantity_delivered, 'delivery_note' => $t->delivery_note,
                    'est_fees' => $t->est_fees, 'est_fuel' => $t->est_fuel, 'estimate' => $t->estimatedCost(),
                    'fees' => $t->fees ?? [], 'fuel' => $t->fuel, 'fuel_standard' => $std, 'fuel_reason' => $t->fuel_reason,
                    'actual' => $t->status === 'done' ? $actual : null, 'status_reason' => $t->status_reason,
                    'overrun' => $t->status === 'done' && $t->planned ? TripCost::overrunPercent($actual, $t->estimatedCost()) : null,
                    'overrun_alert' => $t->status === 'done' && $t->planned && TripCost::isOverrun($actual, $t->estimatedCost(), $threshold),
                    'unavailable' => $t->status === 'planned' && ! $t->vehicle->isAvailableOn($t->date),
                ];
            }),
            'allowances' => $allowances,
            'expenses' => Expense::with('line', 'vehicle')->where('week_id', $week->id)->whereDate('date', $day)->orderByDesc('id')->get()->map(fn (Expense $e) => [
                'id' => $e->id, 'label' => $e->label, 'line' => $e->line->label, 'vehicle' => $e->vehicle?->plate, 'amount' => $e->amount,
                'receipt' => $e->receipt_path ? '/storage/'.$e->receipt_path : null, 'waived' => $e->receipt_waived,
            ]),
            'balance' => [
                'available' => $summary['available_funds'],
                'spent_today' => $spentToday,
                'spent_total' => $summary['spent_total'],
                'remaining' => $summary['remaining_funds'],
                'lines' => array_values(array_filter($summary['lines'], fn ($l) => $l['decision'] !== 'rejected')),
            ],
            'threshold' => $threshold,
            'options' => [
                'lines' => $week->lines->filter->isValidated()->map(fn (BudgetLine $l) => ['id' => $l->id, 'label' => $l->label, 'category' => $l->category])->values(),
                'needs' => OfficeNeed::where('week_id', $week->id)->where('status', 'planned')->get(['id', 'label']),
                'feeTypes' => FeeType::active()->orderBy('id')->get(['id', 'label', 'default_amount']),
                'vehicles' => $vehicles->map(fn ($v) => ['id' => $v->id, 'plate' => $v->plate, 'mode' => $v->mode, 'driver_id' => $v->driver_id, 'driver' => $v->driver?->name, 'available' => $v->isAvailableOn($date)]),
                'drivers' => Driver::active()->orderBy('name')->get(['id', 'name']),
                'goods' => Goods::active()->orderBy('label')->get(['id', 'label', 'unit', 'fuel_category']),
                'quarries' => Quarry::active()->orderBy('name')->get(['id', 'name']),
                'sites' => Site::with('client')->active()->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'client' => $s->client->name]),
                'fuel' => ['sable' => Settings::fuelFor('sable', $date), 'gravier' => Settings::fuelFor('gravier', $date), 'ciment_fer' => Settings::fuelFor('ciment_fer', $date)],
                'allowance' => ['full' => Settings::get('allowance_full', $date), 'half' => Settings::get('allowance_half', $date)],
            ],
        ]);
    }

    /** Marque une course comme réalisée, ou corrige une course déjà réalisée. */
    public function realize(Request $request, Trip $trip, WeekService $weeks)
    {
        $week = $trip->week;
        $weeks->assertCanSpend($week, $week->lines->firstWhere('category', 'appro'));
        if (! in_array($trip->status, ['planned', 'done'], true)) {
            WeekService::fail('Cette course est reportée ou annulée.');
        }
        $data = $this->actualData($request, $trip->goods, $trip->date);
        if ($trip->status === 'planned' && ! $trip->vehicle->isAvailableOn($trip->date)) {
            WeekService::fail($trip->vehicle->plate.' est en panne : réaffectez la course avant de la saisir.');
        }
        if ($request->hasFile('receipt')) {
            $data['receipt_path'] = $request->file('receipt')->store('justificatifs', 'public');
        }
        unset($data['receipt']);
        $trip->update($data + ['status' => 'done', 'done_at' => $trip->done_at ?? now()]);

        return $this->done('Course enregistrée · coût réel '.self::money($trip->actualCost()).'.');
    }

    public function postpone(Request $request, Trip $trip)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['postponed', 'cancelled'])],
            'status_reason' => ['required', 'string', 'max:200'],
        ]);
        if ($trip->status !== 'planned') {
            WeekService::fail('Seule une course planifiée peut être reportée ou annulée.');
        }
        $trip->update($data);

        return $this->done('Course '.($data['status'] === 'postponed' ? 'reportée' : 'annulée').'.');
    }

    public function reassign(Request $request, Trip $trip)
    {
        $data = $request->validate([
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')],
            'driver_id' => ['nullable', Rule::exists('drivers', 'id')],
            'time' => ['nullable', 'date_format:H:i'],
        ]);
        if ($trip->status !== 'planned') {
            WeekService::fail('Seule une course planifiée peut être réaffectée.');
        }
        $vehicle = Vehicle::with('breakdowns')->findOrFail($data['vehicle_id']);
        if (! $vehicle->isAvailableOn($trip->date)) {
            WeekService::fail($vehicle->plate.' n\'est pas disponible ce jour-là.');
        }
        $trip->update([
            'vehicle_id' => $vehicle->id,
            'driver_id' => $data['driver_id'] ?? $vehicle->driver_id,
            'time' => $data['time'] ?? $trip->time,
        ]);

        return $this->done('Course réaffectée à '.$vehicle->plate.'.');
    }

    /** Course réalisée sans avoir été planifiée : marquée « hors planning ». */
    public function offPlan(Request $request, Week $week, WeekService $weeks)
    {
        $weeks->assertCanSpend($week, $week->lines->firstWhere('category', 'appro'));
        $base = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:'.$week->starts_on->toDateString(), 'before_or_equal:'.$week->ends_on->toDateString()],
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')],
            'driver_id' => ['nullable', Rule::exists('drivers', 'id')],
            'quarry_id' => ['nullable', Rule::exists('quarries', 'id')],
            'site_id' => ['nullable', Rule::exists('sites', 'id')],
            'goods_id' => ['required', Rule::exists('goods', 'id')],
            'quantity' => ['required', 'numeric', 'min:0'],
        ]);
        $vehicle = Vehicle::with('breakdowns')->findOrFail($base['vehicle_id']);
        $date = CarbonImmutable::parse($base['date']);
        if (! $vehicle->isAvailableOn($date)) {
            WeekService::fail($vehicle->plate.' est en panne ce jour-là (RG-04).');
        }
        $goods = Goods::findOrFail($base['goods_id']);
        $actual = $this->actualData($request, $goods, $date);
        if ($request->hasFile('receipt')) {
            $actual['receipt_path'] = $request->file('receipt')->store('justificatifs', 'public');
        }
        unset($actual['receipt']);

        $trip = Trip::create($base + $actual + [
            'week_id' => $week->id,
            'driver_id' => $base['driver_id'] ?? $vehicle->driver_id,
            'planned' => false,
            'status' => 'done',
            'done_at' => now(),
            'created_by' => $request->user()->id,
        ]);

        return $this->done('Course hors planning ajoutée · '.self::money($trip->actualCost()).' imputés aux approvisionnements.');
    }

    public function allowance(Request $request, Week $week, WeekService $weeks)
    {
        $weeks->assertCanSpend($week, $week->lines->firstWhere('category', 'appro'));
        $data = $request->validate([
            'driver_id' => ['required', Rule::exists('drivers', 'id')],
            'date' => ['required', 'date', 'after_or_equal:'.$week->starts_on->toDateString(), 'before_or_equal:'.$week->ends_on->toDateString()],
            'kind' => ['required', Rule::in(['full', 'half'])],
            'trips_count' => ['required', 'integer', 'min:1'],
        ]);
        $driver = Driver::with('vehicle')->findOrFail($data['driver_id']);
        $amount = Settings::get($data['kind'] === 'full' ? 'allowance_full' : 'allowance_half', $data['date']);

        SupplyAllowance::updateOrCreate(
            ['driver_id' => $driver->id, 'date' => $data['date']],
            ['week_id' => $week->id, 'vehicle_id' => $driver->vehicle?->id, 'trips_count' => $data['trips_count'], 'kind' => $data['kind'], 'amount' => $amount, 'created_by' => $request->user()->id],
        );

        return $this->done('Forfait de '.self::money($amount).' confirmé pour '.$driver->name.' (imputé aux approvisionnements).');
    }

    public function destroyAllowance(SupplyAllowance $allowance)
    {
        if ($allowance->week->isClosed()) {
            WeekService::fail('Semaine clôturée.');
        }
        $allowance->delete();

        return $this->done('Forfait annulé.');
    }

    public function expense(Request $request, Week $week, WeekService $weeks)
    {
        $data = $request->validate([
            'budget_line_id' => ['required', Rule::exists('budget_lines', 'id')->where('week_id', $week->id)],
            'date' => ['required', 'date', 'after_or_equal:'.$week->starts_on->toDateString(), 'before_or_equal:'.$week->ends_on->toDateString()],
            'label' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'integer', 'min:1'],
            'vehicle_id' => ['nullable', Rule::exists('vehicles', 'id')],
            'office_need_id' => ['nullable', Rule::exists('office_needs', 'id')->where('week_id', $week->id)],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        $line = BudgetLine::findOrFail($data['budget_line_id']);
        $weeks->assertCanSpend($week, $line);
        if ($line->requires_detail && empty($data['vehicle_id']) && empty($data['office_need_id']) && mb_strlen($data['label']) < 10) {
            WeekService::fail('Cette rubrique exige un bilan détaillé : précisez la dépense.');
        }
        $data['receipt_path'] = $request->hasFile('receipt') ? $request->file('receipt')->store('justificatifs', 'public') : null;
        unset($data['receipt']);
        $week->expenses()->create($data + ['created_by' => $request->user()->id]);

        return $this->done('Dépense de '.self::money($data['amount']).' imputée à « '.$line->label.' »'.($data['receipt_path'] ? '.' : ' · justificatif à fournir.'));
    }

    public function receipt(Request $request, Expense $expense)
    {
        $request->validate(['receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120']]);
        $expense->update(['receipt_path' => $request->file('receipt')->store('justificatifs', 'public')]);

        return $this->done('Justificatif joint à « '.$expense->label.' ».');
    }

    public function destroyExpense(Expense $expense)
    {
        if ($expense->week->isClosed()) {
            WeekService::fail('Semaine clôturée.');
        }
        $expense->delete();

        return $this->done('Dépense supprimée.');
    }

    /** Frais réels, carburant (motif obligatoire si différent du forfait), quantité livrée, bon de livraison. */
    private function actualData(Request $request, Goods $goods, CarbonImmutable $date): array
    {
        $data = $request->validate([
            'fees' => ['present', 'array'],
            'fees.*.label' => ['required', 'string', 'max:60'],
            'fees.*.amount' => ['required', 'integer', 'min:0'],
            'fuel' => ['required', 'integer', 'min:0'],
            'fuel_reason' => ['nullable', 'string', 'max:200'],
            'quantity_delivered' => ['nullable', 'numeric', 'min:0'],
            'delivery_note' => ['nullable', 'string', 'max:40'],
            'time' => ['nullable', 'date_format:H:i'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        $standard = Settings::fuelFor($goods->fuel_category, $date);
        if (TripCost::fuelNeedsReason($data['fuel'], $standard) && trim((string) ($data['fuel_reason'] ?? '')) === '') {
            WeekService::fail('Le forfait carburant diffère du standard ('.self::money($standard).') : le motif est obligatoire (RG-06).');
        }
        if (! TripCost::fuelNeedsReason($data['fuel'], $standard)) {
            $data['fuel_reason'] = null;
        }
        $data['fees'] = array_values(array_filter($data['fees'], fn ($f) => (int) $f['amount'] > 0));

        return array_filter($data, fn ($v, $k) => $k !== 'time' || $v !== null, ARRAY_FILTER_USE_BOTH);
    }
}
