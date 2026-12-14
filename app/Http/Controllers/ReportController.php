<?php

namespace App\Http\Controllers;

use App\Models\Week;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Bilans hebdomadaires : budget global, approvisionnements, maintenance, bureau, recettes (GC-F12). */
class ReportController extends Controller
{
    public function show(Request $request, ReportService $reports)
    {
        $week = $this->week($request);
        if (! $week) {
            return Inertia::render('Reports', ['week' => null]);
        }

        return Inertia::render('Reports', [
            'week' => $week->toOption() + [
                'closed_at' => $week->closed_at?->format('d/m/Y'),
                'closer' => $week->closer?->name,
                'comment' => $week->closing_comment,
            ],
            'tab' => $request->query('tab', 'budget'),
            'budget' => $reports->budget($week),
            'supply' => $reports->supply($week),
            'maintenance' => $reports->maintenance($week),
            'office' => $reports->office($week),
            'revenue' => $reports->revenue($week),
        ]);
    }

    /** Export CSV (séparateur ; et BOM UTF-8, ouvert directement par Excel). */
    public function export(Week $week, string $type, ReportService $reports): StreamedResponse
    {
        [$headers, $rows] = match ($type) {
            'budget' => [
                ['Rubrique', 'Reliquat entrant', 'Prévu validé', 'Réalisé', 'Écart', 'Reliquat sortant'],
                array_map(fn ($r) => [$r['label'], $r['carryover'], $r['validated'], $r['spent'], $r['gap'], $r['reliquat']], $reports->budget($week)['rows']),
            ],
            'approvisionnements' => [
                ['Véhicule', 'Chauffeur', 'Courses prévues', 'Courses réalisées', 'Frais de route', 'Carburant', 'Écart carburant', 'Forfaits', 'Coût réel', 'Coût prévu', 'Coût moyen'],
                array_map(fn ($r) => [$r['vehicle'], $r['driver'], $r['planned'], $r['done'], $r['fees'], $r['fuel'], $r['fuel_gap'], $r['allowances'], $r['real'], $r['estimated'], $r['avg']], $reports->supply($week)['rows']),
            ],
            'maintenance' => [
                ['Date', 'Camion', 'Type', 'Pièces', 'Montant pièces', 'Main-d\'œuvre', 'Prestataire', 'Total'],
                array_map(fn ($r) => [$r['date'], $r['vehicle'], $r['type'], $r['parts'], $r['parts_amount'], $r['labor'], $r['provider'], $r['total']], $reports->maintenance($week)['interventions']),
            ],
            'bureau' => [
                ['Besoin', 'Prévu', 'Réalisé', 'Écart'],
                array_map(fn ($r) => [$r['label'], $r['planned'], $r['spent'], $r['gap']], $reports->office($week)['rows']),
            ],
            'recettes' => [
                ['Camion', 'Chauffeur', 'Objectif attendu', 'Objectif ajusté', 'Recettes', 'Écart', 'Taux (%)', 'Journées', 'Demi-journées', 'Pannes', 'Affectations', 'Fériés'],
                array_map(fn ($r) => [$r['plate'], $r['driver'], $r['expected'], $r['adjusted'], $r['realized'], $r['gap'], $r['rate'], $r['counts']['T'], $r['counts']['D'], $r['counts']['P'], $r['counts']['A'], $r['counts']['F']], $reports->revenue($week)['rows']),
            ],
            default => abort(404),
        };

        $filename = 'ouego-bilan-'.$type.'-'.$week->code().'.csv';

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers, ';');
            foreach ($rows as $row) {
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
