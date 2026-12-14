<?php

namespace App\Domain;

/**
 * Forfait journalier d'un chauffeur « recette » affecté à l'approvisionnement (RG-19) :
 * journée complète à partir du seuil de voyages, demi-journée en dessous.
 */
final class AllowanceRule
{
    /** @return array{kind: ?string, amount: int} */
    public static function propose(int $trips, int $threshold, int $fullAmount, int $halfAmount): array
    {
        if ($trips <= 0) {
            return ['kind' => null, 'amount' => 0];
        }

        return $trips >= $threshold
            ? ['kind' => 'full', 'amount' => $fullAmount]
            : ['kind' => 'half', 'amount' => $halfAmount];
    }
}
