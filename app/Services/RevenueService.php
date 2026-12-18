<?php

namespace App\Services;

use App\Domain\RevenueMath;
use App\Models\DriverPayment;
use App\Models\Holiday;
use App\Models\Trip;
use App\Models\TruckDay;
use App\Models\TruckTarget;
use App\Models\Week;
use Carbon\CarbonImmutable;

/**
 * Grille des recettes camion × jour et indicateurs associés (GC-F08, RG-17, RG-18).
 */
class RevenueService
{
    /**
     * @param  int|null  $dayLimit  ne compter que les N premiers jours (comparaison à période égale)
     */
    public function grid(Week $week, ?CarbonImmutable $today = null, ?int $dayLimit = null): array
    {
        $today ??= CarbonImmutable::today();
        $coefficients = Settings::coefficients($week->starts_on);
        $days = $week->days();
        if ($dayLimit !== null) {
            $days = array_slice($days, 0, $dayLimit);
        }

        $targets = TruckTarget::with('vehicle.driver', 'vehicle.breakdowns', 'vehicle.rentalClient')->where('week_id', $week->id)->get()
            ->sortBy(fn ($t) => $t->vehicle->plate)->values();
        $records = TruckDay::with('client')->where('week_id', $week->id)->get()
            ->keyBy(fn ($d) => $d->vehicle_id.'|'.$d->date->toDateString());
        $holidays = Holiday::whereBetween('date', [$week->starts_on->toDateString(), $week->ends_on->toDateString()])->get()
            ->keyBy(fn ($h) => $h->date->toDateString());
        $tripDays = Trip::where('week_id', $week->id)->whereIn('status', ['planned', 'done'])->get()
            ->map(fn ($t) => $t->vehicle_id.'|'.$t->date->toDateString())->unique()->flip();
        $extraPayments = DriverPayment::where('week_id', $week->id)->get()->groupBy('driver_id');

        $rows = [];
        $fleet = ['expected' => 0, 'adjusted' => 0, 'realized' => 0, 'counts' => array_fill_keys(RevenueMath::STATUSES, 0), 'missing_today' => 0];
        $dayTotals = array_fill(0, count($days), 0);

        foreach ($targets as $target) {
            $vehicle = $target->vehicle;
            $cells = [];
            $recorded = [];
            foreach ($days as $i => $day) {
                $key = $vehicle->id.'|'.$day->toDateString();
                $record = $records[$key] ?? null;
                $locked = $day->greaterThan($today);
                $suggested = null;
                if (! $record && ! $locked) {
                    $suggested = match (true) {
                        isset($holidays[$day->toDateString()]) => 'F',
                        $vehicle->breakdowns->where('severity', 'blocking')->contains(fn ($b) => $b->covers($day)) => 'P',
                        isset($tripDays[$key]) => 'A',
                        default => null,
                    };
                    if ($day->isSameDay($today)) {
                        $fleet['missing_today']++;
                    }
                }
                if ($record) {
                    $recorded[] = ['status' => $record->status, 'amount' => $record->amount];
                    $dayTotals[$i] += $record->amount;
                }
                $cells[] = [
                    'date' => $day->toDateString(),
                    'status' => $record?->status,
                    'amount' => $record?->amount,
                    'payment_mode' => $record?->payment_mode,
                    'client_id' => $record?->client_id,
                    'client' => $record?->client?->name,
                    'suggested' => $suggested,
                    'locked' => $locked,
                    'holiday' => $holidays[$day->toDateString()]->label ?? null,
                ];
            }

            $rowCoefficients = $vehicle->isRental() ? RevenueMath::forRental($coefficients) : $coefficients;
            $summary = RevenueMath::summarize($target->expected_amount, $recorded, $rowCoefficients);
            $received = $summary['realized'] + (int) ($vehicle->driver_id ? ($extraPayments[$vehicle->driver_id] ?? collect())->sum('amount') : 0);

            $rows[] = [
                'target_id' => $target->id,
                'vehicle_id' => $vehicle->id,
                'plate' => $vehicle->plate,
                'driver_id' => $vehicle->driver_id,
                'driver' => $vehicle->driver?->name,
                'mode' => $vehicle->mode,
                'rental_client_id' => $vehicle->rental_client_id,
                'rental_client' => $vehicle->rentalClient?->name,
                'rental_daily_rate' => $vehicle->rental_daily_rate,
                'coefficients' => $rowCoefficients,
                'expected' => $target->expected_amount,
                'daily' => $summary['daily'],
                'adjusted' => $summary['adjusted'],
                'realized' => $summary['realized'],
                'gap' => $summary['gap'],
                'rate' => $summary['rate'],
                'counts' => $summary['counts'],
                'received' => $received,
                'balance' => $received - $summary['adjusted'],
                'cells' => $cells,
            ];

            $fleet['expected'] += $target->expected_amount;
            $fleet['adjusted'] += $summary['adjusted'];
            $fleet['realized'] += $summary['realized'];
            foreach ($summary['counts'] as $s => $n) {
                $fleet['counts'][$s] += $n;
            }
        }

        $fleet['gap'] = $fleet['realized'] - $fleet['adjusted'];
        $fleet['rate'] = RevenueMath::rate($fleet['realized'], $fleet['adjusted']);
        $fleet['vehicle_days'] = count($rows) * count($days);
        $fleet['unset'] = $fleet['vehicle_days'] - array_sum($fleet['counts']);

        return [
            'rows' => $rows,
            'days' => array_map(fn ($d) => ['date' => $d->toDateString(), 'label' => ucfirst($d->locale('fr')->isoFormat('ddd D')), 'today' => $d->isSameDay($today)], $days),
            'day_totals' => $dayTotals,
            'fleet' => $fleet,
            'coefficients' => $coefficients,
        ];
    }

    /** Nombre de jours écoulés dans la semaine (6 si elle est passée). */
    public function elapsedDays(Week $week, ?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();
        if ($today->lessThan($week->starts_on)) {
            return 0;
        }

        return min(6, (int) $week->starts_on->diffInDays($today) + 1);
    }
}
