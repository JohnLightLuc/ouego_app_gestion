<?php

namespace App\Domain;

use InvalidArgumentException;

/**
 * Recettes des camions en mode « recette » ou « location » (RG-17, RG-18).
 * Statuts journaliers : T journée, D demi-journée, P panne, A affecté à un client, F jour férié.
 */
final class RevenueMath
{
    public const STATUSES = ['T', 'D', 'P', 'A', 'F'];

    public const DEFAULT_COEFFICIENTS = ['T' => 1.0, 'D' => 0.5, 'P' => 1.0, 'A' => 0.0, 'F' => 0.0];

    public const WORKING_DAYS = 6;

    /** Véhicule en location : un jour de panne n'est pas facturé au client, il ne compte donc pas dans l'attendu. */
    public static function forRental(array $coefficients): array
    {
        return ['P' => 0.0] + $coefficients;
    }

    public static function dailyTarget(int $expected, int $workingDays = self::WORKING_DAYS): float
    {
        return $workingDays > 0 ? $expected / $workingDays : 0.0;
    }

    /**
     * @param  array<int, array{status: string, amount?: int}>  $days  jours saisis (les jours sans statut ne comptent pas)
     * @param  array<string, float>  $coefficients
     * @return array{expected:int, daily:int, adjusted:int, realized:int, gap:int, rate:?float, counts:array<string,int>}
     */
    public static function summarize(int $expected, array $days, array $coefficients = self::DEFAULT_COEFFICIENTS, int $workingDays = self::WORKING_DAYS): array
    {
        $daily = self::dailyTarget($expected, $workingDays);
        $adjusted = 0.0;
        $realized = 0;
        $counts = array_fill_keys(self::STATUSES, 0);

        foreach ($days as $day) {
            $status = $day['status'];
            if (! array_key_exists($status, $coefficients)) {
                throw new InvalidArgumentException("Statut journalier inconnu : {$status}");
            }
            $adjusted += $daily * (float) $coefficients[$status];
            $realized += (int) ($day['amount'] ?? 0);
            $counts[$status]++;
        }

        $adjusted = (int) round($adjusted);

        return [
            'expected' => $expected,
            'daily' => (int) round($daily),
            'adjusted' => $adjusted,
            'realized' => $realized,
            'gap' => $realized - $adjusted,
            'rate' => self::rate($realized, $adjusted),
            'counts' => $counts,
        ];
    }

    /** Taux de réalisation = recettes ÷ objectif ajusté × 100, arrondi à deux décimales. */
    public static function rate(int $realized, int $adjusted): ?float
    {
        return $adjusted > 0 ? round($realized / $adjusted * 100, 2) : null;
    }

    /** Évolution en % par rapport à la période précédente. */
    public static function evolution(int|float|null $current, int|float|null $previous): ?float
    {
        if ($current === null || $previous === null || (float) $previous === 0.0) {
            return null;
        }

        return round(($current - $previous) / $previous * 100, 2);
    }

    /** Écart en points entre deux taux. */
    public static function pointsDelta(?float $current, ?float $previous): ?float
    {
        if ($current === null || $previous === null) {
            return null;
        }

        return round($current - $previous, 2);
    }
}
