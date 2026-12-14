<?php

namespace App\Services;

use App\Domain\RevenueMath;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Paramètres de calcul avec date d'effet (GC-F14, RG-14) : une modification ne change pas les semaines déjà saisies.
 */
class Settings
{
    public const DEFINITIONS = [
        'fuel_sable' => ['label' => 'Forfait carburant · Sable', 'help' => 'Sable fin, sable lavé', 'unit' => 'F', 'group' => 'Forfaits carburant (par voyage)', 'default' => 20000],
        'fuel_gravier' => ['label' => 'Forfait carburant · Gravier', 'help' => 'Gravier 5/15, 15/25', 'unit' => 'F', 'group' => 'Forfaits carburant (par voyage)', 'default' => 35000],
        'fuel_ciment_fer' => ['label' => 'Forfait carburant · Ciment et fer', 'help' => 'Ciment, fer', 'unit' => 'F', 'group' => 'Forfaits carburant (par voyage)', 'default' => 30000],
        'allowance_full' => ['label' => 'Forfait journée complète', 'help' => 'Chauffeur recette affecté à l\'approvisionnement (RG-19)', 'unit' => 'F', 'group' => 'Forfaits approvisionnement', 'default' => 10000],
        'allowance_half' => ['label' => 'Forfait demi-journée', 'help' => 'RG-19', 'unit' => 'F', 'group' => 'Forfaits approvisionnement', 'default' => 5000],
        'allowance_threshold' => ['label' => 'Seuil pour une journée complète', 'help' => 'Nombre de voyages dans la journée', 'unit' => 'voyages', 'group' => 'Forfaits approvisionnement', 'default' => 3],
        'coef_T' => ['label' => 'Coefficient · journée travaillée', 'help' => '', 'unit' => '×', 'group' => 'Objectif de recettes', 'default' => 1],
        'coef_D' => ['label' => 'Coefficient · demi-journée', 'help' => '', 'unit' => '×', 'group' => 'Objectif de recettes', 'default' => 0.5],
        'coef_P' => ['label' => 'Coefficient · panne', 'help' => 'Une panne ne réduit pas l\'objectif sauf décision d\'OUEGO', 'unit' => '×', 'group' => 'Objectif de recettes', 'default' => 1],
        'coef_A' => ['label' => 'Coefficient · affecté à un client', 'help' => 'Le chauffeur passe en approvisionnement', 'unit' => '×', 'group' => 'Objectif de recettes', 'default' => 0],
        'coef_F' => ['label' => 'Coefficient · jour férié', 'help' => 'Jour non travaillé', 'unit' => '×', 'group' => 'Objectif de recettes', 'default' => 0],
        'default_weekly_target' => ['label' => 'Objectif hebdomadaire par défaut', 'help' => 'Pré-rempli chaque semaine, par camion', 'unit' => 'F', 'group' => 'Objectif de recettes', 'default' => 900000],
        'maintenance_envelope' => ['label' => 'Enveloppe maintenance hebdomadaire', 'help' => 'RG-07', 'unit' => 'F', 'group' => 'Budget, alertes et sécurité', 'default' => 1000000],
        'trip_overrun_pct' => ['label' => 'Seuil d\'alerte d\'écart sur une course', 'help' => 'Coût réel comparé à l\'estimation', 'unit' => '%', 'group' => 'Budget, alertes et sécurité', 'default' => 20],
        'doc_alert_days' => ['label' => 'Alerte avant échéance des documents', 'help' => 'Visite technique, assurance, permis', 'unit' => 'jours', 'group' => 'Budget, alertes et sécurité', 'default' => 15],
        'idle_logout_minutes' => ['label' => 'Déconnexion automatique', 'help' => 'Après inactivité', 'unit' => 'min', 'group' => 'Budget, alertes et sécurité', 'default' => 30],
    ];

    private static array $cache = [];

    public static function get(string $key, CarbonInterface|string|null $date = null): float|int
    {
        if (! isset(self::DEFINITIONS[$key])) {
            throw new \InvalidArgumentException("Paramètre inconnu : {$key}");
        }
        $day = $date ? CarbonImmutable::parse($date)->toDateString() : now()->toDateString();
        $cacheKey = $key.'@'.$day;

        if (! array_key_exists($cacheKey, self::$cache)) {
            $value = Setting::where('key', $key)
                ->whereDate('effective_from', '<=', $day)
                ->orderByDesc('effective_from')->orderByDesc('id')
                ->value('value');
            self::$cache[$cacheKey] = $value ?? self::DEFINITIONS[$key]['default'];
        }

        $raw = self::$cache[$cacheKey];

        return str_starts_with($key, 'coef_') ? (float) $raw : (int) $raw;
    }

    public static function all(CarbonInterface|string|null $date = null): array
    {
        $out = [];
        foreach (array_keys(self::DEFINITIONS) as $key) {
            $out[$key] = self::get($key, $date);
        }

        return $out;
    }

    public static function fuelFor(string $category, CarbonInterface|string|null $date = null): int
    {
        return (int) self::get('fuel_'.$category, $date);
    }

    /** @return array<string, float> */
    public static function coefficients(CarbonInterface|string|null $date = null): array
    {
        $out = [];
        foreach (RevenueMath::STATUSES as $s) {
            $out[$s] = (float) self::get('coef_'.$s, $date);
        }

        return $out;
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
