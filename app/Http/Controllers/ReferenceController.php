<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Driver;
use App\Models\FeeType;
use App\Models\Goods;
use App\Models\Quarry;
use App\Models\RouteTemplate;
use App\Models\Site;
use App\Models\Vehicle;
use App\Models\Week;
use App\Services\WeekService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Référentiels : véhicules, chauffeurs, carrières, marchandises, clients et chantiers, frais, modèles de trajet (GC-F02). */
class ReferenceController extends Controller
{
    private const MODELS = [
        'vehicles' => Vehicle::class,
        'drivers' => Driver::class,
        'quarries' => Quarry::class,
        'goods' => Goods::class,
        'clients' => Client::class,
        'sites' => Site::class,
        'fees' => FeeType::class,
    ];

    public function index(Request $request)
    {
        $today = CarbonImmutable::today();
        $soon = fn ($d) => $d ? ($d->lessThan($today) ? 'expired' : ($d->lessThanOrEqualTo($today->addDays(15)) ? 'soon' : null)) : null;

        return Inertia::render('References', [
            'tab' => $request->query('tab', 'vehicles'),
            'vehicles' => Vehicle::with('driver', 'rentalClient')->orderBy('plate')->get()->map(fn (Vehicle $v) => [
                'id' => $v->id, 'plate' => $v->plate, 'type' => $v->type, 'capacity' => $v->capacity, 'mode' => $v->mode,
                'weekly_target' => $v->weekly_target, 'rental_client_id' => $v->rental_client_id, 'rental_client' => $v->rentalClient?->name,
                'rental_daily_rate' => $v->rental_daily_rate, 'driver_id' => $v->driver_id, 'driver' => $v->driver?->name, 'status' => $v->status,
                'inspection_due_on' => $v->inspection_due_on?->toDateString(), 'insurance_due_on' => $v->insurance_due_on?->toDateString(),
                'inspection_alert' => $soon($v->inspection_due_on), 'insurance_alert' => $soon($v->insurance_due_on),
                'archived' => (bool) $v->archived_at,
            ]),
            'drivers' => Driver::orderBy('name')->get()->map(fn (Driver $d) => [
                'id' => $d->id, 'name' => $d->name, 'phone' => $d->phone, 'license_no' => $d->license_no,
                'license_expires_on' => $d->license_expires_on?->toDateString(), 'license_alert' => $soon($d->license_expires_on),
                'pay_mode' => $d->pay_mode, 'is_active' => $d->is_active, 'archived' => (bool) $d->archived_at,
            ]),
            'quarries' => Quarry::orderBy('name')->get()->map(fn ($q) => $q->only(['id', 'name', 'location', 'contact', 'goods']) + ['archived' => (bool) $q->archived_at]),
            'goods' => Goods::orderBy('label')->get()->map(fn ($g) => $g->only(['id', 'label', 'unit', 'fuel_category']) + ['archived' => (bool) $g->archived_at]),
            'clients' => Client::orderBy('name')->get()->map(fn ($c) => $c->only(['id', 'name', 'type', 'phone', 'address']) + ['archived' => (bool) $c->archived_at]),
            'sites' => Site::with('client')->orderBy('name')->get()->map(fn ($s) => $s->only(['id', 'client_id', 'name', 'location', 'contact', 'status']) + ['client' => $s->client->name, 'archived' => (bool) $s->archived_at]),
            'fees' => FeeType::orderBy('id')->get()->map(fn ($f) => $f->only(['id', 'label', 'default_amount']) + ['archived' => (bool) $f->archived_at]),
            'routes' => RouteTemplate::with('quarry', 'site')->get()->map(fn ($r) => [
                'id' => $r->id, 'quarry_id' => $r->quarry_id, 'site_id' => $r->site_id, 'quarry' => $r->quarry->name, 'site' => $r->site->name,
                'fees' => $r->fees, 'total' => $r->feesTotal(),
            ]),
            'enums' => [
                'vehicleModes' => Vehicle::MODES, 'vehicleStatuses' => Vehicle::STATUSES, 'payModes' => Driver::PAY_MODES,
                'fuelCategories' => Goods::FUEL_CATEGORIES, 'units' => Goods::UNITS, 'clientTypes' => Client::TYPES, 'siteStatuses' => Site::STATUSES,
            ],
            'canArchive' => $request->user()->isDg(),
        ]);
    }

    public function store(Request $request, string $type)
    {
        if ($type === 'routes') {
            return $this->saveRoute($request);
        }
        $class = $this->model($type);
        $data = $this->clean($type, $request->validate($this->rules($type)));
        $model = $class::create($data);
        if ($model instanceof Vehicle) {
            $this->syncOpenTargets($model);
        }

        return $this->done('Élément ajouté au référentiel.')->with('created_id', $model->id);
    }

    public function update(Request $request, string $type, int $id)
    {
        if ($type === 'routes') {
            return $this->saveRoute($request, $id);
        }
        $class = $this->model($type);
        $model = $class::findOrFail($id);
        $model->update($this->clean($type, $request->validate($this->rules($type, $id))));
        if ($model instanceof Vehicle) {
            $this->syncOpenTargets($model);
        }

        return $this->done('Élément mis à jour.');
    }

    /** Archiver ou restaurer (le Directeur Général archive ; un élément utilisé n'est jamais supprimé). */
    public function toggleArchive(Request $request, string $type, int $id)
    {
        if (! $request->user()->isDg()) {
            WeekService::fail('Seul le Directeur Général archive un élément de référentiel.');
        }
        $model = $this->model($type)::findOrFail($id);
        $model->update(['archived_at' => $model->archived_at ? null : now()]);

        return $this->done($model->archived_at ? 'Élément archivé : il n\'apparaît plus dans les listes de sélection.' : 'Élément restauré.');
    }

    private function model(string $type): string
    {
        abort_unless(isset(self::MODELS[$type]), 404);

        return self::MODELS[$type];
    }

    private function rules(string $type, ?int $id = null): array
    {
        return match ($type) {
            'vehicles' => [
                'plate' => ['required', 'string', 'max:20', Rule::unique('vehicles', 'plate')->ignore($id)],
                'type' => ['required', 'string', 'max:40'],
                'capacity' => ['nullable', 'string', 'max:40'],
                'mode' => ['required', Rule::in(array_keys(Vehicle::MODES))],
                'weekly_target' => ['nullable', 'integer', 'min:0'],
                'rental_client_id' => ['nullable', 'required_if:mode,location', Rule::exists('clients', 'id')],
                'rental_daily_rate' => ['nullable', 'required_if:mode,location', 'integer', 'min:1'],
                'driver_id' => ['nullable', Rule::exists('drivers', 'id')],
                'status' => ['required', Rule::in(array_keys(Vehicle::STATUSES))],
                'inspection_due_on' => ['nullable', 'date'],
                'insurance_due_on' => ['nullable', 'date'],
            ],
            'drivers' => [
                'name' => ['required', 'string', 'max:120'],
                'phone' => ['nullable', 'string', 'max:30'],
                'license_no' => ['nullable', 'string', 'max:40'],
                'license_expires_on' => ['nullable', 'date'],
                'pay_mode' => ['required', Rule::in(array_keys(Driver::PAY_MODES))],
                'is_active' => ['boolean'],
            ],
            'quarries' => [
                'name' => ['required', 'string', 'max:120'],
                'location' => ['nullable', 'string', 'max:150'],
                'contact' => ['nullable', 'string', 'max:120'],
                'goods' => ['nullable', 'string', 'max:200'],
            ],
            'goods' => [
                'label' => ['required', 'string', 'max:80'],
                'unit' => ['required', Rule::in(Goods::UNITS)],
                'fuel_category' => ['required', Rule::in(array_keys(Goods::FUEL_CATEGORIES))],
            ],
            'clients' => [
                'name' => ['required', 'string', 'max:120'],
                'type' => ['required', Rule::in(array_keys(Client::TYPES))],
                'phone' => ['nullable', 'string', 'max:30'],
                'address' => ['nullable', 'string', 'max:200'],
            ],
            'sites' => [
                'client_id' => ['required', Rule::exists('clients', 'id')],
                'name' => ['required', 'string', 'max:120'],
                'location' => ['nullable', 'string', 'max:150'],
                'contact' => ['nullable', 'string', 'max:120'],
                'status' => ['required', Rule::in(array_keys(Site::STATUSES))],
            ],
            'fees' => [
                'label' => ['required', 'string', 'max:60'],
                'default_amount' => ['nullable', 'integer', 'min:0'],
            ],
        };
    }

    /** Le contrat de location n'a de sens qu'en mode location ; l'objectif hebdomadaire, qu'en mode recette. */
    private function clean(string $type, array $data): array
    {
        if ($type !== 'vehicles') {
            return $data;
        }
        if ($data['mode'] !== 'location') {
            $data['rental_client_id'] = null;
            $data['rental_daily_rate'] = null;
        }

        return $data;
    }

    /**
     * Les semaines non clôturées suivent le véhicule : il entre dans la grille des recettes s'il y manquait,
     * et un véhicule en location prend l'attendu de son contrat (tarif journalier × 6).
     */
    private function syncOpenTargets(Vehicle $vehicle): void
    {
        if ($vehicle->archived_at || ! in_array($vehicle->mode, Vehicle::REVENUE_MODES, true)) {
            return;
        }
        $weeks = Week::where('status', '!=', 'cloturee')->whereDate('ends_on', '>=', CarbonImmutable::today()->toDateString())->get();
        foreach ($weeks as $week) {
            $target = $week->targets()->firstOrNew(['vehicle_id' => $vehicle->id]);
            if (! $target->exists || $vehicle->isRental()) {
                $target->expected_amount = $vehicle->weeklyExpected($week->starts_on);
                $target->save();
            }
        }
    }

    private function saveRoute(Request $request, ?int $id = null)
    {
        $data = $request->validate([
            'quarry_id' => ['required', Rule::exists('quarries', 'id')],
            'site_id' => ['required', Rule::exists('sites', 'id'), Rule::unique('route_templates')->where('quarry_id', $request->input('quarry_id'))->ignore($id)],
            'fees' => ['present', 'array'],
            'fees.*.label' => ['required', 'string', 'max:60'],
            'fees.*.amount' => ['required', 'integer', 'min:0'],
        ], ['site_id.unique' => 'Un modèle existe déjà pour ce trajet.']);
        $id ? RouteTemplate::findOrFail($id)->update($data) : RouteTemplate::create($data);

        return $this->done('Modèle de trajet enregistré.');
    }
}
