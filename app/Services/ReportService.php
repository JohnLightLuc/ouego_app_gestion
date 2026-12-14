<?php

namespace App\Services;

use App\Domain\BudgetMath;
use App\Domain\RevenueMath;
use App\Models\Breakdown;
use App\Models\Expense;
use App\Models\Intervention;
use App\Models\SupplyAllowance;
use App\Models\Trip;
use App\Models\Week;

/**
 * Bilans hebdomadaires générés à partir des saisies (GC-F12).
 */
class ReportService
{
    public function __construct(private WeekService $weeks, private RevenueService $revenue) {}

    public function budget(Week $week): array
    {
        $s = $this->weeks->summary($week);

        return [
            'rows' => array_map(fn ($l) => [
                'label' => $l['label'],
                'carryover' => $l['carryover'],
                'validated' => $l['validated'] ?? 0,
                'spent' => $l['spent'],
                'gap' => $l['spent'] - ($l['validated'] ?? 0),
                'gap_pct' => ($l['validated'] ?? 0) > 0 ? round(($l['spent'] - $l['validated']) / $l['validated'] * 100, 1) : null,
                'reliquat' => $l['reliquat'],
            ], array_values(array_filter($s['lines'], fn ($l) => $l['decision'] !== 'rejected'))),
            'totals' => [
                'carryover' => $s['carryover_total'],
                'validated' => $s['validated_total'],
                'spent' => $s['spent_total'],
                'funds' => $s['available_funds'],
                'reliquat' => $s['global_reliquat'],
            ],
        ];
    }

    public function supply(Week $week): array
    {
        $trips = Trip::with('vehicle.driver', 'goods')->where('week_id', $week->id)->get();
        $allowances = SupplyAllowance::where('week_id', $week->id)->get()->groupBy('vehicle_id');
        $rows = [];
        foreach ($trips->groupBy('vehicle_id') as $vehicleId => $group) {
            $done = $group->where('status', 'done');
            $planned = $group->where('planned', true);
            $fees = $done->sum(fn ($t) => array_sum(array_column($t->fees ?? [], 'amount')));
            $fuel = $done->sum('fuel');
            $fuelStandard = $done->sum(fn ($t) => Settings::fuelFor($t->goods->fuel_category, $t->date));
            $forfaits = (int) ($allowances[$vehicleId] ?? collect())->sum('amount');
            $real = $fees + $fuel + $forfaits;
            $estimated = $planned->sum(fn ($t) => $t->estimatedCost());
            $quantities = [];
            foreach ($done as $t) {
                $unit = $t->goods->unit;
                $quantities[$unit] = ($quantities[$unit] ?? 0) + ($t->quantity_delivered ?? $t->quantity);
            }
            $categories = ['sable' => 0, 'gravier' => 0, 'ciment_fer' => 0];
            foreach ($done as $t) {
                $categories[$t->goods->fuel_category]++;
            }
            $vehicle = $group->first()->vehicle;
            $rows[] = [
                'vehicle' => $vehicle->plate,
                'driver' => $vehicle->driver?->name,
                'planned' => $planned->count(),
                'done' => $done->count(),
                'off_plan' => $group->where('planned', false)->where('status', 'done')->count(),
                'rate' => $planned->count() ? round($done->where('planned', true)->count() / $planned->count() * 100) : null,
                'categories' => $categories,
                'quantities' => $quantities,
                'fees' => $fees,
                'fuel' => $fuel,
                'fuel_gap' => $fuel - $fuelStandard,
                'allowances' => $forfaits,
                'real' => $real,
                'estimated' => $estimated,
                'gap' => $real - $estimated,
                'avg' => $done->count() ? (int) round($real / $done->count()) : null,
            ];
        }

        $sum = fn ($k) => array_sum(array_column($rows, $k));

        return [
            'rows' => $rows,
            'totals' => [
                'planned' => $sum('planned'), 'done' => $sum('done'), 'fees' => $sum('fees'), 'fuel' => $sum('fuel'),
                'fuel_gap' => $sum('fuel_gap'), 'allowances' => $sum('allowances'), 'real' => $sum('real'),
                'estimated' => $sum('estimated'), 'gap' => $sum('real') - $sum('estimated'),
                'avg' => $sum('done') ? (int) round($sum('real') / $sum('done')) : null,
            ],
        ];
    }

    public function maintenance(Week $week): array
    {
        $summary = $this->weeks->summary($week);
        $line = collect($summary['lines'])->firstWhere('category', 'maintenance');
        $interventions = Intervention::with('vehicle')->where('week_id', $week->id)->orderBy('date')->get();
        $breakdowns = Breakdown::with('vehicle')
            ->where('started_at', '<=', $week->ends_on->endOfDay())
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $week->starts_on))->get();

        return [
            'envelope' => $line['validated'] ?? 0,
            'spent' => (int) $interventions->sum(fn ($i) => $i->total()),
            'reliquat' => $line['reliquat'] ?? 0,
            'interventions' => $interventions->map(fn ($i) => [
                'date' => $i->date->format('d/m'), 'vehicle' => $i->vehicle->plate, 'type' => Intervention::TYPES[$i->type],
                'parts' => $i->parts_label, 'parts_amount' => $i->parts_amount, 'labor' => $i->labor_amount,
                'provider' => $i->provider, 'total' => $i->total(),
            ])->all(),
            'by_vehicle' => $interventions->groupBy(fn ($i) => $i->vehicle->plate)->map(fn ($g, $plate) => ['vehicle' => $plate, 'total' => $g->sum(fn ($i) => $i->total())])->values()->all(),
            'breakdowns' => $breakdowns->count(),
            'days_down' => $breakdowns->sum(fn (Breakdown $b) => $b->daysDown($week->ends_on)),
        ];
    }

    public function office(Week $week): array
    {
        $line = $week->lines()->where('category', 'bureau')->first();
        $needs = $week->officeNeeds()->with('expenses')->get();
        $rows = $needs->map(fn ($n) => [
            'label' => $n->label,
            'status' => $n->status,
            'planned' => $n->status === 'planned' ? $n->amount() : 0,
            'spent' => (int) $n->expenses->sum('amount'),
        ])->map(fn ($r) => $r + ['gap' => $r['spent'] - $r['planned']])->all();
        $unplanned = $line ? Expense::where('budget_line_id', $line->id)->whereNull('office_need_id')->get() : collect();
        $spent = array_sum(array_column($rows, 'spent')) + (int) $unplanned->sum('amount');
        $validated = $line?->validatedOrZero() ?? 0;

        return [
            'rows' => $rows,
            'unplanned' => $unplanned->map(fn ($e) => ['date' => $e->date->format('d/m'), 'label' => $e->label, 'amount' => $e->amount])->all(),
            'planned' => $line?->planned_amount ?? 0,
            'validated' => $validated,
            'spent' => $spent,
            'reliquat' => BudgetMath::lineReliquat($validated, $spent),
        ];
    }

    public function revenue(Week $week): array
    {
        $grid = $this->revenue->grid($week);
        $previous = $week->previous();
        $prev = $previous ? $this->revenue->grid($previous)['fleet'] : null;

        return [
            'rows' => array_map(fn ($r) => array_intersect_key($r, array_flip(['plate', 'driver', 'expected', 'adjusted', 'realized', 'gap', 'rate', 'counts', 'received', 'balance'])), $grid['rows']),
            'fleet' => $grid['fleet'],
            'evolution' => [
                'realized' => RevenueMath::evolution($grid['fleet']['realized'], $prev['realized'] ?? null),
                'rate' => RevenueMath::pointsDelta($grid['fleet']['rate'], $prev['rate'] ?? null),
                'previous' => $previous?->code(),
            ],
        ];
    }
}
