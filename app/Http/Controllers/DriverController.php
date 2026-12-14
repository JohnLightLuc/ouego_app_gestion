<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use App\Models\DriverPayment;
use App\Models\SupplyAllowance;
use App\Models\Trip;
use App\Models\TruckDay;
use App\Services\RevenueService;
use App\Services\WeekService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Suivi des chauffeurs : versements, forfaits, présences (GC-F10). */
class DriverController extends Controller
{
    public function index(Request $request, RevenueService $revenue)
    {
        $week = $this->week($request);
        $grid = $week ? collect($revenue->grid($week)['rows'])->keyBy('driver_id') : collect();
        $today = CarbonImmutable::today();

        $drivers = Driver::with('vehicle')->active()->orderBy('name')->get()->map(function (Driver $d) use ($week, $grid, $today) {
            $row = $grid[$d->id] ?? null;
            $days = [];
            if ($week) {
                $records = TruckDay::where('week_id', $week->id)->where('driver_id', $d->id)->get()->keyBy(fn ($r) => $r->date->toDateString());
                $trips = Trip::where('week_id', $week->id)->where('driver_id', $d->id)->whereIn('status', ['planned', 'done'])->get()->groupBy(fn ($t) => $t->date->toDateString());
                foreach ($week->days() as $day) {
                    $key = $day->toDateString();
                    $days[] = [
                        'date' => $key, 'label' => ucfirst($day->isoFormat('ddd D')), 'future' => $day->greaterThan($today),
                        'status' => $records[$key]->status ?? null, 'amount' => $records[$key]->amount ?? null,
                        'trips' => isset($trips[$key]) ? $trips[$key]->count() : 0,
                    ];
                }
            }

            return [
                'id' => $d->id, 'name' => $d->name, 'phone' => $d->phone, 'license_no' => $d->license_no,
                'license_expires_on' => $d->license_expires_on?->format('d/m/Y'),
                'license_soon' => $d->license_expires_on && $d->license_expires_on->lessThanOrEqualTo($today->addDays(15)),
                'pay_mode' => $d->pay_mode, 'vehicle' => $d->vehicle?->plate,
                'expected' => $row['adjusted'] ?? null, 'received' => $row['received'] ?? null, 'balance' => $row['balance'] ?? null,
                'counts' => $row['counts'] ?? null,
                'allowances' => $week ? (int) SupplyAllowance::where('week_id', $week->id)->where('driver_id', $d->id)->sum('amount') : 0,
                'payments' => $week ? DriverPayment::where('week_id', $week->id)->where('driver_id', $d->id)->get()->map(fn ($p) => ['date' => $p->date->format('d/m'), 'amount' => $p->amount, 'mode' => $p->mode, 'note' => $p->note]) : [],
                'days' => $days,
            ];
        });

        return Inertia::render('Drivers', [
            'week' => $week?->toOption(),
            'drivers' => $drivers,
            'modes' => ['Espèces', 'Mobile money'],
        ]);
    }

    public function payment(Request $request, Driver $driver, WeekService $weeks)
    {
        $week = $this->week($request);
        if (! $week || $week->isClosed()) {
            WeekService::fail('Aucune semaine ouverte pour enregistrer ce versement.');
        }
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'mode' => ['required', Rule::in(['Espèces', 'Mobile money'])],
            'date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:150'],
        ]);
        DriverPayment::create($data + ['week_id' => $week->id, 'driver_id' => $driver->id, 'created_by' => $request->user()->id]);

        return $this->done('Versement de '.self::money($data['amount']).' enregistré pour '.$driver->name.'.');
    }
}
