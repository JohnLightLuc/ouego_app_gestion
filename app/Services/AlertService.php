<?php

namespace App\Services;

use App\Models\Disbursement;
use App\Models\Driver;
use App\Models\Loan;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Week;
use Carbon\CarbonImmutable;

/**
 * Alertes et actions en attente du tableau de bord (GC-F13).
 */
class AlertService
{
    public function __construct(private WeekService $weeks, private RevenueService $revenue) {}

    public function alerts(?Week $week, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $alerts = [];

        if ($week) {
            foreach ($this->weeks->summary($week)['lines'] as $line) {
                if ($line['validated'] !== null && $line['spent'] > $line['validated']) {
                    $alerts[] = $this->alert('red', 'Budget', $line['label'].' : dépassement de '.$this->f($line['spent'] - $line['validated']),
                        $this->f($line['spent']).' dépensés pour '.$this->f($line['validated']).' validés ('.$line['rate'].' %)', '/budget');
                }
            }
            foreach ($this->revenue->grid($week, $today)['rows'] as $row) {
                if ($row['balance'] < 0 && $row['driver']) {
                    $alerts[] = $this->alert('orange', 'Chauffeur', 'Versements en retard · '.$row['driver'],
                        $this->f($row['received']).' reçus sur '.$this->f($row['adjusted']).' attendus cette semaine', '/chauffeurs');
                }
            }
        }

        $trips = Trip::with('vehicle.breakdowns', 'goods')->where('status', 'planned')
            ->whereDate('date', '>=', $today->toDateString())->get()
            ->filter(fn (Trip $t) => ! $t->vehicle->isAvailableOn($t->date));
        foreach ($trips->groupBy('vehicle_id') as $group) {
            $alerts[] = $this->alert('orange', 'Course', 'Course(s) à réaffecter · '.$group->first()->vehicle->plate.' indisponible',
                $group->count().' course(s) planifiée(s) à partir du '.$group->min('date')->format('d/m'), '/journee');
        }

        $days = (int) Settings::get('doc_alert_days', $today);
        $limit = $today->addDays($days);
        foreach (Vehicle::active()->get() as $v) {
            foreach (['inspection_due_on' => 'Visite technique', 'insurance_due_on' => 'Assurance'] as $field => $label) {
                if ($v->$field && $v->$field->lessThanOrEqualTo($limit)) {
                    $expired = $v->$field->lessThan($today);
                    $alerts[] = $this->alert($expired ? 'red' : 'blue', 'Document', $label.($expired ? ' expirée' : ' à renouveler').' · '.$v->plate,
                        ($expired ? 'Échéance dépassée depuis le ' : 'Expire le ').$v->$field->format('d/m/Y'), '/referentiels?tab=vehicles');
                }
            }
        }
        foreach (Driver::active()->whereNotNull('license_expires_on')->get() as $d) {
            if ($d->license_expires_on->lessThanOrEqualTo($limit)) {
                $alerts[] = $this->alert($d->license_expires_on->lessThan($today) ? 'red' : 'blue', 'Document', 'Permis · '.$d->name,
                    'Expire le '.$d->license_expires_on->format('d/m/Y'), '/referentiels?tab=drivers');
            }
        }

        foreach (Loan::with('vehicle', 'payments')->get() as $loan) {
            $late = $loan->schedule()->overduePeriods($loan->paidPeriods(), $today);
            if ($late) {
                $alerts[] = $this->alert('red', 'Banque', 'Mensualité en retard · '.$loan->vehicle->plate,
                    count($late).' échéance(s) impayée(s) · '.$this->f(count($late) * $loan->monthly_amount).' (contrat '.$loan->contract_no.')', '/financement');
            }
        }

        $rank = ['red' => 0, 'orange' => 1, 'blue' => 2];
        usort($alerts, fn ($a, $b) => $rank[$a['tone']] <=> $rank[$b['tone']]);

        return $alerts;
    }

    public function pendingActions(User $user, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $actions = [];

        if ($user->isDg()) {
            foreach (Week::where('status', 'soumise')->get() as $w) {
                $actions[] = ['title' => 'Budget '.$w->code().' à valider', 'detail' => 'Soumis le '.$w->submitted_at?->format('d/m/Y à H:i'), 'cta' => 'Examiner', 'href' => '/validation?week='.$w->id];
            }
            foreach (Week::whereIn('status', Week::SPENDABLE)->get() as $w) {
                $s = $this->weeks->summary($w);
                if ($s['remaining_to_disburse'] > 0) {
                    $actions[] = ['title' => 'Décaissement restant · '.$w->code(), 'detail' => $this->f($s['remaining_to_disburse']).' sur un complément de '.$this->f($s['complement']), 'cta' => 'Décaisser', 'href' => '/validation?week='.$w->id];
                }
                foreach ($w->lines()->where('decision', 'pending')->get() as $line) {
                    $actions[] = ['title' => 'Rubrique proposée · '.$line->label, 'detail' => $this->f($line->planned_amount).' · semaine '.$w->code(), 'cta' => 'Examiner', 'href' => '/validation?week='.$w->id];
                }
            }
            foreach (Week::where('status', 'en_cloture')->get() as $w) {
                $actions[] = ['title' => 'Clôture '.$w->code().' à valider', 'detail' => 'Préparée le '.$w->closing_prepared_at?->format('d/m/Y'), 'cta' => 'Valider', 'href' => '/cloture?week='.$w->id];
            }
        } else {
            foreach (Week::where('status', 'rejetee')->get() as $w) {
                $actions[] = ['title' => 'Budget '.$w->code().' à corriger', 'detail' => 'Rubrique(s) rejetée(s) par le Directeur Général', 'cta' => 'Corriger', 'href' => '/budget?week='.$w->id];
            }
            foreach (Disbursement::with('week')->whereNull('confirmed_at')->get() as $d) {
                $actions[] = ['title' => 'Réception à confirmer · '.$this->f($d->amount), 'detail' => $d->mode.' du '.$d->paid_on->format('d/m/Y').' · '.$d->week->code(), 'cta' => 'Confirmer', 'href' => '/budget?week='.$d->week_id];
            }
            $count = Trip::where('status', 'planned')->whereDate('date', '<=', $today->toDateString())->count();
            if ($count) {
                $actions[] = ['title' => $count.' course(s) à saisir', 'detail' => 'Courses planifiées jusqu\'à aujourd\'hui sans statut', 'cta' => 'Saisir', 'href' => '/journee'];
            }
        }

        return $actions;
    }

    private function alert(string $tone, string $tag, string $title, string $detail, string $href): array
    {
        return compact('tone', 'tag', 'title', 'detail', 'href');
    }

    private function f(int $n): string
    {
        return number_format($n, 0, ',', ' ').' F';
    }
}
