<?php

namespace App\Http\Controllers;

use App\Models\Breakdown;
use App\Models\Intervention;
use App\Models\Trip;
use App\Models\Vehicle;
use App\Models\Week;
use App\Services\WeekService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Pannes et maintenance de la flotte (GC-F09). */
class MaintenanceController extends Controller
{
    public function show(Request $request, WeekService $weeks)
    {
        $week = $this->week($request);
        $summary = $week ? $weeks->summary($week) : null;
        $line = $summary ? collect($summary['lines'])->firstWhere('category', 'maintenance') : null;

        $breakdowns = Breakdown::with('vehicle')
            ->where(fn ($q) => $q->whereNull('ended_at')
                ->when($week, fn ($q) => $q->orWhere('ended_at', '>=', $week->starts_on)))
            ->orderByDesc('started_at')->limit(30)->get();

        $since = CarbonImmutable::today()->subWeeks(12);
        $history = Vehicle::active()->orderBy('plate')->get()->map(function (Vehicle $v) use ($since) {
            $bks = Breakdown::where('vehicle_id', $v->id)->where('started_at', '>=', $since)->get();
            $cost = Intervention::where('vehicle_id', $v->id)->where('date', '>=', $since)->get()->sum(fn ($i) => $i->total());

            return ['vehicle' => $v->plate, 'breakdowns' => $bks->count(), 'days' => $bks->sum(fn ($b) => $b->daysDown()), 'cost' => $cost];
        })->filter(fn ($r) => $r['breakdowns'] || $r['cost'])->sortByDesc('cost')->values();

        return Inertia::render('Maintenance', [
            'week' => $week ? $week->toOption() + ['spendable' => $week->isSpendable()] : null,
            'envelope' => $line ? ['validated' => $line['validated'] ?? 0, 'spent' => $line['spent'], 'reliquat' => $line['reliquat']] : null,
            'breakdowns' => $breakdowns->map(fn (Breakdown $b) => [
                'id' => $b->id, 'vehicle' => $b->vehicle->plate, 'vehicle_id' => $b->vehicle_id, 'severity' => $b->severity,
                'severity_label' => Breakdown::SEVERITIES[$b->severity], 'description' => $b->description, 'garage' => $b->garage,
                'started_at' => $b->started_at->format('d/m/Y H:i'), 'ended_at' => $b->ended_at?->format('d/m/Y H:i'),
                'open' => $b->isOpen(), 'days' => $b->daysDown(),
                'impacted' => $b->isOpen() && $b->severity === 'blocking'
                    ? Trip::where('vehicle_id', $b->vehicle_id)->where('status', 'planned')->where('date', '>=', $b->started_at->toDateString())->count() : 0,
            ]),
            'interventions' => $week ? Intervention::with('vehicle')->where('week_id', $week->id)->orderByDesc('date')->get()->map(fn (Intervention $i) => [
                'id' => $i->id, 'date' => $i->date->format('d/m'), 'vehicle' => $i->vehicle->plate, 'type' => $i->type, 'type_label' => Intervention::TYPES[$i->type],
                'parts' => $i->parts_label, 'parts_amount' => $i->parts_amount, 'labor' => $i->labor_amount, 'provider' => $i->provider, 'total' => $i->total(),
                'receipt' => $i->receipt_path ? '/storage/'.$i->receipt_path : null,
            ]) : [],
            'history' => $history,
            'vehicles' => Vehicle::active()->orderBy('plate')->get(['id', 'plate', 'mode', 'status']),
            'fleet' => ['total' => Vehicle::active()->count(), 'down' => Vehicle::active()->where('status', 'broken')->count()],
        ]);
    }

    public function storeBreakdown(Request $request)
    {
        $data = $request->validate([
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')],
            'started_at' => ['required', 'date'],
            'severity' => ['required', Rule::in(array_keys(Breakdown::SEVERITIES))],
            'description' => ['required', 'string', 'max:200'],
            'garage' => ['nullable', 'string', 'max:120'],
        ]);
        $breakdown = DB::transaction(function () use ($data, $request) {
            $b = Breakdown::create($data + ['created_by' => $request->user()->id]);
            if ($b->severity === 'blocking') {
                $b->vehicle->update(['status' => 'broken']);
            }

            return $b;
        });
        $impacted = $breakdown->severity === 'blocking'
            ? Trip::where('vehicle_id', $breakdown->vehicle_id)->where('status', 'planned')->where('date', '>=', $breakdown->started_at->toDateString())->count() : 0;

        return $this->done('Panne déclarée sur '.$breakdown->vehicle->plate.($impacted ? ' · '.$impacted.' course(s) planifiée(s) à réaffecter.' : '.'));
    }

    public function endBreakdown(Request $request, Breakdown $breakdown)
    {
        $data = $request->validate(['ended_at' => ['nullable', 'date']]);
        DB::transaction(function () use ($breakdown, $data) {
            $breakdown->update(['ended_at' => $data['ended_at'] ?? now()]);
            $stillDown = Breakdown::where('vehicle_id', $breakdown->vehicle_id)->whereNull('ended_at')->where('severity', 'blocking')->exists();
            if (! $stillDown && $breakdown->vehicle->status === 'broken') {
                $breakdown->vehicle->update(['status' => 'available']);
            }
        });

        return $this->done($breakdown->vehicle->plate.' remis en service.');
    }

    public function storeIntervention(Request $request, Week $week, WeekService $weeks)
    {
        $weeks->assertCanSpend($week, $week->lines()->where('category', 'maintenance')->first());
        $data = $request->validate([
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')],
            'breakdown_id' => ['nullable', Rule::exists('breakdowns', 'id')],
            'date' => ['required', 'date', 'after_or_equal:'.$week->starts_on->toDateString(), 'before_or_equal:'.$week->ends_on->toDateString()],
            'type' => ['required', Rule::in(array_keys(Intervention::TYPES))],
            'parts_label' => ['required', 'string', 'max:150'],
            'parts_amount' => ['required', 'integer', 'min:0'],
            'labor_amount' => ['required', 'integer', 'min:0'],
            'provider' => ['nullable', 'string', 'max:120'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        $data['receipt_path'] = $request->hasFile('receipt') ? $request->file('receipt')->store('justificatifs', 'public') : null;
        unset($data['receipt']);
        $i = $week->interventions()->create($data + ['created_by' => $request->user()->id]);
        $line = collect($weeks->summary($week)['lines'])->firstWhere('category', 'maintenance');

        return $this->done('Intervention de '.self::money($i->total()).' imputée à la maintenance'
            .(($line['reliquat'] ?? 0) < 0 ? ' · enveloppe dépassée de '.self::money(-$line['reliquat']) : '').'.');
    }

    public function destroyIntervention(Intervention $intervention)
    {
        if ($intervention->week->isClosed()) {
            WeekService::fail('Semaine clôturée.');
        }
        $intervention->delete();

        return $this->done('Intervention supprimée.');
    }
}
