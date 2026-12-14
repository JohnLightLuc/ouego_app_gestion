<?php

namespace App\Services;

use App\Domain\RevenueMath;
use App\Models\Week;
use Carbon\CarbonImmutable;

/**
 * Indicateurs du tableau de bord : semaine en cours à date et dernière semaine clôturée (GC-F13).
 */
class DashboardService
{
    public function __construct(private WeekService $weeks, private RevenueService $revenue) {}

    public function period(Week $week, bool $toDate, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $limit = $toDate ? max(1, $this->revenue->elapsedDays($week, $today)) : 6;
        $grid = $this->revenue->grid($week, $today, $limit);
        $previous = $week->previous();
        $prevGrid = $previous ? $this->revenue->grid($previous, $today, $limit) : null;

        $f = $grid['fleet'];
        $p = $prevGrid['fleet'] ?? null;

        return [
            'week' => $week->toOption(),
            'compare_label' => $previous
                ? 'Comparé à '.$previous->code().($toDate && $limit < 6 ? ' sur les '.$limit.' premiers jours' : '')
                : 'Aucune semaine précédente',
            'kpis' => [
                ['key' => 'realized', 'label' => 'Recettes réalisées', 'value' => $f['realized'], 'evolution' => RevenueMath::evolution($f['realized'], $p['realized'] ?? null), 'unit' => 'pct'],
                ['key' => 'expected', 'label' => 'Objectif attendu', 'value' => $f['expected'], 'evolution' => RevenueMath::evolution($f['expected'], $p['expected'] ?? null), 'unit' => 'pct'],
                ['key' => 'adjusted', 'label' => $toDate ? 'Objectif ajusté à date' : 'Objectif ajusté', 'value' => $f['adjusted'], 'evolution' => RevenueMath::evolution($f['adjusted'], $p['adjusted'] ?? null), 'unit' => 'pct'],
                ['key' => 'gap', 'label' => 'Écart', 'value' => $f['gap'], 'evolution' => $p ? $f['gap'] - $p['gap'] : null, 'unit' => 'amount'],
                ['key' => 'rate', 'label' => 'Taux de réalisation', 'value' => $f['rate'], 'evolution' => RevenueMath::pointsDelta($f['rate'], $p['rate'] ?? null), 'unit' => 'pts'],
            ],
            'trucks' => array_map(fn ($r) => [
                'plate' => $r['plate'], 'driver' => $r['driver'], 'realized' => $r['realized'], 'adjusted' => $r['adjusted'], 'rate' => $r['rate'],
            ], $grid['rows']),
            'days' => $f['counts'] + ['unset' => $f['unset']],
            'budget' => $this->weeks->summary($week),
        ];
    }

    /** Recettes et taux des 12 dernières semaines clôturées. */
    public function trend(int $count = 12): array
    {
        return Week::where('status', 'cloturee')->orderByDesc('starts_on')->limit($count)->get()->reverse()->values()
            ->map(function (Week $w) {
                $fleet = $this->revenue->grid($w)['fleet'];

                return ['code' => $w->code(), 'realized' => $fleet['realized'], 'rate' => $fleet['rate']];
            })->all();
    }
}
