<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use App\Models\Goods;
use App\Models\Quarry;
use App\Models\RouteTemplate;
use App\Models\Site;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Models\Week;
use App\Services\Settings;
use App\Services\WeekService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Annexe d'approvisionnement : planification des courses de la semaine (GC-F04). */
class SupplyPlanController extends Controller
{
    public function show(Request $request, WeekService $weeks)
    {
        $week = $this->week($request);
        if (! $week) {
            return Inertia::render('SupplyPlan', ['week' => null]);
        }
        $weeks->syncAnnexes($week);

        $vehicles = Vehicle::with('driver', 'breakdowns')->active()->where('status', '!=', 'out_of_service')->orderBy('plate')->get();
        $trips = Trip::with('vehicle', 'driver', 'goods', 'quarry', 'site.client')
            ->where('week_id', $week->id)->where('planned', true)->orderBy('date')->orderBy('time')->get();

        $driverDay = $trips->whereNotNull('driver_id')->groupBy(fn ($t) => $t->driver_id.'|'.$t->date->toDateString())
            ->map(fn ($g) => $g->pluck('vehicle_id')->unique()->count());

        return Inertia::render('SupplyPlan', [
            'week' => $week->toOption() + ['editable' => $week->isEditable() || $week->isSpendable(), 'budget_editable' => $week->isEditable()],
            'days' => array_map(fn ($d) => ['date' => $d->toDateString(), 'label' => ucfirst($d->isoFormat('ddd D'))], $week->days()),
            'vehicles' => $vehicles->map(fn (Vehicle $v) => [
                'id' => $v->id, 'plate' => $v->plate, 'mode' => $v->mode, 'driver_id' => $v->driver_id, 'driver' => $v->driver?->name,
                'unavailable' => collect($week->days())->filter(fn ($d) => ! $v->isAvailableOn($d))->map->toDateString()->values(),
            ]),
            'trips' => $trips->map(fn (Trip $t) => [
                'id' => $t->id, 'date' => $t->date->toDateString(), 'time' => $t->time, 'status' => $t->status,
                'vehicle_id' => $t->vehicle_id, 'plate' => $t->vehicle->plate, 'driver' => $t->driver?->name,
                'quarry' => $t->quarry?->name, 'site' => $t->site?->name, 'client' => $t->site?->client?->name,
                'goods' => $t->goods->label, 'category' => $t->goods->fuel_category, 'quantity' => $t->quantity, 'unit' => $t->goods->unit,
                'est_fees' => $t->est_fees, 'est_fuel' => $t->est_fuel, 'cost' => $t->estimatedCost(),
                'conflict' => ! $t->vehicle->isAvailableOn($t->date) ? 'Véhicule en panne ce jour (RG-04)'
                    : (($t->driver_id && ($driverDay[$t->driver_id.'|'.$t->date->toDateString()] ?? 0) > 1) ? 'Chauffeur affecté à deux véhicules ce jour' : null),
            ]),
            'totals' => $weeks->supplyTotals($week),
            'options' => $this->options($week),
        ]);
    }

    public function store(Request $request, Week $week, WeekService $weeks)
    {
        $this->assertPlannable($week);
        $data = $this->validated($request, $week);
        $vehicle = Vehicle::with('breakdowns')->findOrFail($data['vehicle_id']);
        $date = CarbonImmutable::parse($data['date']);
        if (! $vehicle->isAvailableOn($date)) {
            WeekService::fail($vehicle->plate.' est en panne le '.$date->format('d/m').' : aucune course ne peut y être planifiée (RG-04).');
        }
        $goods = Goods::findOrFail($data['goods_id']);
        $count = $data['count'] ?? 1;

        DB::transaction(function () use ($data, $week, $vehicle, $goods, $count, $request) {
            for ($i = 0; $i < $count; $i++) {
                Trip::create([
                    'week_id' => $week->id,
                    'date' => $data['date'],
                    'time' => $data['time'] ?? null,
                    'vehicle_id' => $vehicle->id,
                    'driver_id' => $data['driver_id'] ?? $vehicle->driver_id,
                    'quarry_id' => $data['quarry_id'] ?? null,
                    'goods_id' => $goods->id,
                    'site_id' => $data['site_id'] ?? null,
                    'quantity' => $data['quantity'],
                    'planned' => true,
                    'status' => 'planned',
                    'est_fees' => $data['est_fees'] ?? $this->routeFees($data['quarry_id'] ?? null, $data['site_id'] ?? null),
                    'est_fuel' => Settings::fuelFor($goods->fuel_category, $data['date']),
                    'created_by' => $request->user()->id,
                ]);
            }
        });
        $weeks->syncAnnexes($week);

        return $this->done($count.' course(s) ajoutée(s) à l\'annexe.');
    }

    public function update(Request $request, Trip $trip, WeekService $weeks)
    {
        $this->assertPlannable($trip->week);
        if ($trip->status !== 'planned') {
            WeekService::fail('Seule une course planifiée peut être modifiée ici.');
        }
        $data = $request->validate([
            'quantity' => ['sometimes', 'numeric', 'min:0'],
            'time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'est_fees' => ['sometimes', 'integer', 'min:0'],
        ]);
        $trip->update($data);
        $weeks->syncAnnexes($trip->week);

        return $this->done('Course mise à jour.');
    }

    public function destroy(Trip $trip, WeekService $weeks)
    {
        $this->assertPlannable($trip->week);
        if ($trip->status !== 'planned') {
            WeekService::fail('Une course réalisée ne peut pas être supprimée.');
        }
        $week = $trip->week;
        $trip->delete();
        $weeks->syncAnnexes($week);

        return $this->done('Course retirée de l\'annexe.');
    }

    /** Duplique la planification de la semaine précédente (mêmes jours, mêmes véhicules). */
    public function duplicate(Request $request, Week $week, WeekService $weeks)
    {
        if (! $week->isEditable()) {
            WeekService::fail('L\'annexe n\'est plus modifiable.');
        }
        $previous = $week->previous();
        if (! $previous) {
            WeekService::fail('Aucune semaine précédente à dupliquer.');
        }
        $created = 0;
        $skipped = 0;
        DB::transaction(function () use ($previous, $week, $request, &$created, &$skipped) {
            foreach (Trip::with('vehicle.breakdowns', 'goods')->where('week_id', $previous->id)->where('planned', true)->get() as $trip) {
                $date = $trip->date->addWeek();
                if (! $trip->vehicle->isAvailableOn($date) || $trip->vehicle->archived_at) {
                    $skipped++;

                    continue;
                }
                Trip::create([
                    'week_id' => $week->id, 'date' => $date, 'time' => $trip->time, 'vehicle_id' => $trip->vehicle_id,
                    'driver_id' => $trip->driver_id, 'quarry_id' => $trip->quarry_id, 'goods_id' => $trip->goods_id,
                    'site_id' => $trip->site_id, 'quantity' => $trip->quantity, 'planned' => true, 'status' => 'planned',
                    'est_fees' => $trip->est_fees, 'est_fuel' => Settings::fuelFor($trip->goods->fuel_category, $date),
                    'created_by' => $request->user()->id,
                ]);
                $created++;
            }
        });
        $weeks->syncAnnexes($week);

        return $this->done($created.' course(s) reprise(s) de '.$previous->code().($skipped ? ' · '.$skipped.' ignorée(s) (véhicule indisponible)' : '').'.');
    }

    public function misc(Request $request, Week $week, WeekService $weeks)
    {
        if (! $week->isEditable()) {
            WeekService::fail('L\'annexe n\'est plus modifiable.');
        }
        $week->update($request->validate(['supply_misc_amount' => ['required', 'integer', 'min:0']]));
        $weeks->syncAnnexes($week);

        return $this->done('Ligne divers / imprévus mise à jour.');
    }

    private function assertPlannable(Week $week): void
    {
        if (! $week->isEditable() && ! $week->isSpendable()) {
            WeekService::fail('La planification de la semaine '.$week->code().' est fermée.');
        }
    }

    private function validated(Request $request, Week $week): array
    {
        return $request->validate([
            'date' => ['required', 'date', 'after_or_equal:'.$week->starts_on->toDateString(), 'before_or_equal:'.$week->ends_on->toDateString()],
            'time' => ['nullable', 'date_format:H:i'],
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')->whereNull('archived_at')],
            'driver_id' => ['nullable', Rule::exists('drivers', 'id')],
            'quarry_id' => ['nullable', Rule::exists('quarries', 'id')],
            'goods_id' => ['required', Rule::exists('goods', 'id')],
            'site_id' => ['nullable', Rule::exists('sites', 'id')],
            'quantity' => ['required', 'numeric', 'min:0'],
            'est_fees' => ['nullable', 'integer', 'min:0'],
            'count' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);
    }

    private function routeFees(?int $quarryId, ?int $siteId): int
    {
        if (! $quarryId || ! $siteId) {
            return 0;
        }

        return RouteTemplate::where('quarry_id', $quarryId)->where('site_id', $siteId)->first()?->feesTotal() ?? 0;
    }

    private function options(Week $week): array
    {
        return [
            'drivers' => Driver::active()->orderBy('name')->get(['id', 'name', 'pay_mode']),
            'quarries' => Quarry::active()->orderBy('name')->get(['id', 'name']),
            'goods' => Goods::active()->orderBy('label')->get(['id', 'label', 'unit', 'fuel_category']),
            'sites' => Site::with('client')->active()->where('status', 'open')->orderBy('name')->get()
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'client' => $s->client->name]),
            'routes' => RouteTemplate::all()->map(fn ($r) => ['quarry_id' => $r->quarry_id, 'site_id' => $r->site_id, 'fees' => $r->feesTotal()]),
            'fuel' => [
                'sable' => Settings::fuelFor('sable', $week->starts_on),
                'gravier' => Settings::fuelFor('gravier', $week->starts_on),
                'ciment_fer' => Settings::fuelFor('ciment_fer', $week->starts_on),
            ],
        ];
    }
}
