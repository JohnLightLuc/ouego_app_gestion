<?php

namespace App\Domain;

/**
 * Coût d'une course d'approvisionnement (RG-03, RG-06).
 */
final class TripCost
{
    public const FUEL_CATEGORIES = ['sable', 'gravier', 'ciment_fer'];

    /** @param  array<int, array{label?: string, amount: int|string}>  $fees */
    public static function fees(array $fees): int
    {
        return array_sum(array_map(fn ($fee) => (int) ($fee['amount'] ?? 0), $fees));
    }

    /** Coût réel = somme des frais de route + forfait carburant appliqué. */
    public static function actual(array $fees, int $fuel): int
    {
        return self::fees($fees) + $fuel;
    }

    public static function estimated(int $estimatedFees, int $estimatedFuel): int
    {
        return $estimatedFees + $estimatedFuel;
    }

    /** Écart du coût réel à l'estimation, en %. */
    public static function overrunPercent(int $actual, int $estimate): ?float
    {
        return $estimate > 0 ? round(($actual - $estimate) / $estimate * 100, 2) : null;
    }

    /** Vrai quand le coût réel dépasse l'estimation de plus du seuil paramétré (20 % par défaut). */
    public static function isOverrun(int $actual, int $estimate, float $thresholdPercent): bool
    {
        $percent = self::overrunPercent($actual, $estimate);

        return $percent !== null && $percent > $thresholdPercent;
    }

    /** Un forfait carburant différent du standard de la catégorie exige un motif. */
    public static function fuelNeedsReason(int $fuel, int $standard): bool
    {
        return $fuel !== $standard;
    }
}
