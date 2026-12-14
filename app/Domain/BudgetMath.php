<?php

namespace App\Domain;

/**
 * Règles de calcul du budget hebdomadaire (cahier des charges, RG-07 à RG-11).
 * Tous les montants sont des entiers en francs CFA (XOF), sans décimales.
 */
final class BudgetMath
{
    /**
     * Complément à décaisser pour la semaine N : budget validé N − reliquat global N−1.
     * Un reliquat négatif (déficit) s'ajoute ; un reliquat supérieur au budget n'entraîne aucun décaissement.
     */
    public static function complement(int $validatedTotal, int $carryoverTotal): int
    {
        return max(0, $validatedTotal - $carryoverTotal);
    }

    /** Fonds disponibles = reliquat global reporté + montants décaissés dont la réception est confirmée (RG-09). */
    public static function availableFunds(int $carryoverTotal, int $confirmedDisbursed): int
    {
        return $carryoverTotal + $confirmedDisbursed;
    }

    /** Reliquat d'une rubrique = montant validé − dépenses réelles ; négatif = déficit (RG-10). */
    public static function lineReliquat(int $validated, int $spent): int
    {
        return $validated - $spent;
    }

    /** Reliquat global = fonds disponibles − dépenses réelles totales (RG-11). */
    public static function globalReliquat(int $availableFunds, int $spentTotal): int
    {
        return $availableFunds - $spentTotal;
    }

    public static function remainingToDisburse(int $complement, int $alreadyDisbursed): int
    {
        return max(0, $complement - $alreadyDisbursed);
    }

    /** Taux de consommation d'une enveloppe, en %, arrondi à deux décimales. */
    public static function consumptionRate(int $spent, int $validated): ?float
    {
        return $validated > 0 ? round($spent / $validated * 100, 2) : null;
    }
}
