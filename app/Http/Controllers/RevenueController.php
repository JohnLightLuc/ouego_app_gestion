<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\TruckDay;
use App\Models\TruckTarget;
use App\Models\Vehicle;
use App\Models\Week;
use App\Services\RevenueService;
use App\Services\WeekService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Recettes des camions : statut journalier et recette versée (GC-F08). */
class RevenueController extends Controller
{
    public function show(Request $request, RevenueService $revenue)
    {
        $week = $this->week($request);
        if (! $week) {
            return Inertia::render('Revenue', ['week' => null]);
        }

        return Inertia::render('Revenue', [
            'week' => $week->toOption() + ['editable' => ! $week->isClosed()],
            'grid' => $revenue->grid($week),
            'statuses' => TruckDay::STATUSES,
            'paymentModes' => TruckDay::PAYMENT_MODES,
            'clients' => Client::active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function saveDay(Request $request, Week $week)
    {
        $this->assertOpen($week);
        $data = $request->validate([
            'vehicle_id' => ['required', Rule::exists('truck_targets', 'vehicle_id')->where('week_id', $week->id)],
            'date' => ['required', 'date', 'after_or_equal:'.$week->starts_on->toDateString(), 'before_or_equal:'.$week->ends_on->toDateString()],
            'status' => ['required', Rule::in(array_keys(TruckDay::STATUSES))],
            'amount' => ['nullable', 'integer', 'min:0'],
            'payment_mode' => ['nullable', Rule::in(TruckDay::PAYMENT_MODES)],
            'client_id' => ['nullable', 'required_if:status,A', Rule::exists('clients', 'id')],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['client_id.required_if' => 'Indiquez le client auquel le camion est affecté.']);

        if (CarbonImmutable::parse($data['date'])->greaterThan(CarbonImmutable::today())) {
            WeekService::fail('On ne saisit pas une recette pour un jour à venir.');
        }
        $noPayment = in_array($data['status'], ['A', 'F'], true);
        $vehicle = Vehicle::findOrFail($data['vehicle_id']);

        TruckDay::updateOrCreate(
            ['vehicle_id' => $vehicle->id, 'date' => $data['date']],
            [
                'week_id' => $week->id,
                'driver_id' => $vehicle->driver_id,
                'status' => $data['status'],
                'amount' => $noPayment ? 0 : ($data['amount'] ?? 0),
                'payment_mode' => $noPayment ? null : ($data['payment_mode'] ?? 'Espèces'),
                'client_id' => $data['status'] === 'A' ? $data['client_id'] : null,
                'note' => $data['note'] ?? null,
                'created_by' => $request->user()->id,
            ],
        );

        return $this->done($vehicle->plate.' · '.CarbonImmutable::parse($data['date'])->isoFormat('dddd D').' : '.TruckDay::STATUSES[$data['status']].' enregistré.');
    }

    public function clearDay(Request $request, Week $week)
    {
        $this->assertOpen($week);
        $data = $request->validate(['vehicle_id' => ['required', 'integer'], 'date' => ['required', 'date']]);
        TruckDay::where('vehicle_id', $data['vehicle_id'])->whereDate('date', $data['date'])->first()?->delete();

        return $this->done('Saisie effacée.');
    }

    public function target(Request $request, TruckTarget $target)
    {
        $this->assertOpen($target->week);
        $target->update($request->validate(['expected_amount' => ['required', 'integer', 'min:0']]));

        return $this->done('Objectif attendu de '.$target->vehicle->plate.' : '.self::money($target->expected_amount).'.');
    }

    private function assertOpen(Week $week): void
    {
        if ($week->isClosed()) {
            WeekService::fail('La semaine est clôturée : demandez une réouverture au Directeur Général.');
        }
    }
}
