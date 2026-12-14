<?php

namespace App\Services;

use App\Domain\AllowanceRule;
use App\Domain\BudgetMath;
use App\Models\BudgetLine;
use App\Models\Disbursement;
use App\Models\Expense;
use App\Models\Intervention;
use App\Models\SupplyAllowance;
use App\Models\Trip;
use App\Models\TruckDay;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Week;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cycle de vie de la semaine budgétaire : préparation, validation, décaissement, saisie, clôture (GC-F03, F06, F11).
 */
class WeekService
{
    public const DEFAULT_CATEGORIES = ['appro', 'maintenance', 'bureau', 'ouedam', 'autre'];

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['action' => $message]);
    }

    /** Semaine choisie dans le sélecteur, sinon la semaine du jour, sinon la plus récente. */
    public function current(): ?Week
    {
        if ($id = session('week_id')) {
            if ($week = Week::find($id)) {
                return $week;
            }
        }
        $today = CarbonImmutable::today()->toDateString();

        return Week::whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today)->first()
            ?? Week::orderByDesc('starts_on')->first();
    }

    public function lastClosed(?Week $before = null): ?Week
    {
        return Week::where('status', 'cloturee')
            ->when($before, fn ($q) => $q->where('starts_on', '<', $before->starts_on))
            ->orderByDesc('starts_on')->first();
    }

    /** Crée la semaine suivante avec ses rubriques par défaut, les rubriques ajoutées réutilisables et les objectifs des camions. */
    public function createNext(User $by, ?CarbonImmutable $startsOn = null): Week
    {
        $last = Week::orderByDesc('starts_on')->first();
        $start = $startsOn ?? ($last ? $last->starts_on->addWeek() : CarbonImmutable::today()->startOfWeek(CarbonInterface::MONDAY));

        if (Week::whereDate('starts_on', $start->toDateString())->exists()) {
            self::fail('Cette semaine existe déjà.');
        }

        return DB::transaction(function () use ($start, $by, $last) {
            $week = Week::create([
                'starts_on' => $start,
                'ends_on' => $start->addDays(5),
                'status' => 'brouillon',
                'created_by' => $by->id,
            ]);

            $position = 0;
            foreach (self::DEFAULT_CATEGORIES as $category) {
                $week->lines()->create([
                    'category' => $category,
                    'label' => BudgetLine::CATEGORIES[$category],
                    'planned_amount' => $category === 'maintenance' ? Settings::get('maintenance_envelope', $start) : 0,
                    'position' => $position++,
                ]);
            }

            if ($last) {
                $reusable = $last->lines()->where('category', 'custom')->whereIn('decision', ['validated', 'adjusted'])->get();
                foreach ($reusable as $line) {
                    $week->lines()->create([
                        'category' => 'custom',
                        'label' => $line->label,
                        'requires_detail' => $line->requires_detail,
                        'planned_amount' => 0,
                        'position' => $position++,
                    ]);
                }
            }

            foreach (Vehicle::active()->where('mode', 'recette')->get() as $vehicle) {
                $week->targets()->create([
                    'vehicle_id' => $vehicle->id,
                    'expected_amount' => $vehicle->weekly_target ?? Settings::get('default_weekly_target', $start),
                ]);
            }

            if ($last && $last->isClosed()) {
                $this->applyCarryover($last, $week);
            }

            return $week->fresh();
        });
    }

    /** Reporte les reliquats d'une semaine clôturée sur la suivante (RG-11). */
    public function applyCarryover(Week $from, Week $to): void
    {
        $summary = $this->summary($from);
        $to->loadMissing('lines');

        foreach ($to->lines as $line) {
            $source = collect($summary['lines'])->first(fn ($l) => $l['category'] === $line->category
                && ($line->category !== 'custom' || $l['label'] === $line->label));
            $line->update(['carryover_amount' => $source['reliquat'] ?? 0]);
        }

        $to->update(['carryover_total' => $summary['global_reliquat']]);
    }

    // ---------------------------------------------------------------- Annexes

    /** Total de l'annexe d'approvisionnement : coûts estimés + forfaits prévus + divers (GC-F04). */
    public function supplyTotals(Week $week): array
    {
        $trips = Trip::with('vehicle', 'goods')->where('week_id', $week->id)->where('planned', true)
            ->whereIn('status', ['planned', 'done'])->get();

        $byCategory = ['sable' => 0, 'gravier' => 0, 'ciment_fer' => 0];
        foreach ($trips as $trip) {
            $byCategory[$trip->goods->fuel_category] = ($byCategory[$trip->goods->fuel_category] ?? 0) + 1;
        }

        $allowances = 0;
        $threshold = Settings::get('allowance_threshold', $week->starts_on);
        $full = Settings::get('allowance_full', $week->starts_on);
        $half = Settings::get('allowance_half', $week->starts_on);
        $forecast = [];
        $groups = $trips->filter(fn ($t) => $t->vehicle->mode === 'recette' && $t->driver_id)
            ->groupBy(fn ($t) => $t->driver_id.'|'.$t->date->toDateString());
        foreach ($groups as $key => $group) {
            $rule = AllowanceRule::propose($group->count(), $threshold, $full, $half);
            $allowances += $rule['amount'];
            $first = $group->first();
            $forecast[] = [
                'driver' => $first->driver?->name,
                'vehicle' => $first->vehicle->plate,
                'date' => $first->date->toDateString(),
                'trips' => $group->count(),
                'kind' => $rule['kind'],
                'amount' => $rule['amount'],
            ];
        }

        $estimated = $trips->sum(fn (Trip $t) => $t->estimatedCost());
        $misc = (int) $week->supply_misc_amount;

        return [
            'count' => $trips->count(),
            'by_category' => $byCategory,
            'estimated' => $estimated,
            'allowances' => $allowances,
            'allowance_forecast' => $forecast,
            'misc' => $misc,
            'total' => $estimated + $allowances + $misc,
        ];
    }

    public function officeTotal(Week $week): int
    {
        return (int) $week->officeNeeds()->where('status', 'planned')->get()->sum(fn ($n) => $n->amount());
    }

    /** Recopie les totaux des annexes dans les rubriques Approvisionnements et Bureau tant que le budget est modifiable. */
    public function syncAnnexes(Week $week): void
    {
        if (! $week->isEditable()) {
            return;
        }
        $week->lines()->where('category', 'appro')->first()?->update(['planned_amount' => $this->supplyTotals($week)['total']]);
        $week->lines()->where('category', 'bureau')->first()?->update(['planned_amount' => $this->officeTotal($week)]);
    }

    // ---------------------------------------------------------------- Calculs

    /** Dépenses réelles imputées à chaque rubrique (RG-21). */
    public function spentByLine(Week $week): array
    {
        $week->loadMissing('lines');
        $expenses = Expense::where('week_id', $week->id)
            ->selectRaw('budget_line_id, SUM(amount) AS total')->groupBy('budget_line_id')
            ->pluck('total', 'budget_line_id');
        $trips = Trip::where('week_id', $week->id)->where('status', 'done')->get()->sum(fn (Trip $t) => $t->actualCost());
        $allowances = (int) SupplyAllowance::where('week_id', $week->id)->sum('amount');
        $interventions = Intervention::where('week_id', $week->id)->get()->sum(fn ($i) => $i->total());

        $out = [];
        foreach ($week->lines as $line) {
            $spent = (int) ($expenses[$line->id] ?? 0);
            if ($line->category === 'appro') {
                $spent += $trips + $allowances;
            }
            if ($line->category === 'maintenance') {
                $spent += $interventions;
            }
            $out[$line->id] = $spent;
        }

        return $out;
    }

    public function summary(Week $week): array
    {
        $week->load('lines', 'disbursements');
        $spent = $this->spentByLine($week);

        $lines = $week->lines->map(fn (BudgetLine $line) => [
            'id' => $line->id,
            'category' => $line->category,
            'label' => $line->label,
            'planned' => $line->planned_amount,
            'carryover' => $line->carryover_amount,
            'validated' => $line->isValidated() ? $line->validated_amount : null,
            'decision' => $line->decision,
            'decision_label' => BudgetLine::DECISIONS[$line->decision],
            'reason' => $line->decision_reason,
            'requires_detail' => $line->requires_detail,
            'computed' => $line->isComputed(),
            'spent' => $spent[$line->id] ?? 0,
            'reliquat' => BudgetMath::lineReliquat($line->validatedOrZero(), $spent[$line->id] ?? 0),
            'rate' => BudgetMath::consumptionRate($spent[$line->id] ?? 0, $line->validatedOrZero()),
        ])->values()->all();

        $validated = $week->lines->sum(fn (BudgetLine $l) => $l->validatedOrZero());
        $planned = $week->lines->where('decision', '!=', 'rejected')->sum('planned_amount');
        $carry = (int) $week->carryover_total;
        $complement = BudgetMath::complement($validated, $carry);
        $disbursed = (int) $week->disbursements->sum('amount');
        $confirmed = (int) $week->disbursements->whereNotNull('confirmed_at')->sum('amount');
        $funds = BudgetMath::availableFunds($carry, $confirmed);
        $spentTotal = array_sum($spent);

        return [
            'lines' => $lines,
            'planned_total' => (int) $planned,
            'validated_total' => (int) $validated,
            'carryover_total' => $carry,
            'complement' => $complement,
            'disbursed' => $disbursed,
            'confirmed' => $confirmed,
            'remaining_to_disburse' => BudgetMath::remainingToDisburse($complement, $disbursed),
            'available_funds' => $funds,
            'spent_total' => $spentTotal,
            'remaining_funds' => $funds - $spentTotal,
            'global_reliquat' => BudgetMath::globalReliquat($funds, $spentTotal),
            'pending_lines' => $week->lines->where('decision', 'pending')->count(),
        ];
    }

    // ---------------------------------------------------------------- Transitions

    public function submit(Week $week, User $by): void
    {
        if (! $week->isEditable()) {
            self::fail('Le budget n\'est plus modifiable : il a déjà été soumis.');
        }
        DB::transaction(function () use ($week, $by) {
            $this->syncAnnexes($week);
            $week->lines()->where('decision', 'rejected')->update(['decision' => 'pending', 'validated_amount' => null, 'decision_reason' => null]);
            $week->update(['status' => 'soumise', 'submitted_by' => $by->id, 'submitted_at' => now()]);
            Audit::action('submitted', $week, 'Budget '.$week->code().' soumis au Directeur Général', ['status' => 'brouillon'], ['status' => 'soumise']);
        });
    }

    /** Proposition d'une rubrique par l'Office Manager (en préparation ou en cours de semaine). */
    public function proposeLine(Week $week, string $label, int $amount, bool $requiresDetail, User $by): BudgetLine
    {
        if ($week->isClosed() || $week->status === 'en_cloture') {
            self::fail('La semaine est en clôture : impossible d\'ajouter une rubrique.');
        }

        return $week->lines()->create([
            'category' => 'custom',
            'label' => $label,
            'planned_amount' => $amount,
            'requires_detail' => $requiresDetail,
            'proposed_by' => $by->id,
            'position' => (int) $week->lines()->max('position') + 1,
        ]);
    }

    /** Décision du Directeur Général sur une rubrique : validée, ajustée (montant + motif) ou rejetée (motif). */
    public function decideLine(BudgetLine $line, string $decision, ?int $amount, ?string $reason, User $by): void
    {
        $week = $line->week;
        if (! $by->isDg()) {
            self::fail('Seul le Directeur Général peut valider le budget.');
        }
        $midWeek = $week->isSpendable() && $line->decision === 'pending';
        if ($week->status !== 'soumise' && ! $midWeek) {
            self::fail('Cette rubrique n\'est pas en attente de décision.');
        }
        if ($week->submitted_by === $by->id) {
            self::fail('Une même personne ne peut pas soumettre et valider le même budget.');
        }
        if (in_array($decision, ['adjusted', 'rejected'], true) && trim((string) $reason) === '') {
            self::fail('Le motif est obligatoire.');
        }
        if ($decision === 'adjusted' && ($amount === null || $amount < 0 || $amount >= $line->planned_amount)) {
            self::fail('Le montant ajusté doit être inférieur au montant demandé.');
        }

        $before = ['decision' => $line->decision, 'validated_amount' => $line->validated_amount];
        $line->update([
            'decision' => $decision,
            'validated_amount' => match ($decision) {
                'validated' => $line->planned_amount,
                'adjusted' => $amount,
                default => null,
            },
            'decision_reason' => $decision === 'validated' ? null : $reason,
        ]);
        Audit::action($decision === 'rejected' ? 'rejected' : 'validated', $line,
            'Rubrique '.$line->label.' '.$week->code().' : '.BudgetLine::DECISIONS[$decision],
            $before, ['decision' => $decision, 'validated_amount' => $line->validated_amount, 'motif' => $reason]);
    }

    /** Envoi de la décision : budget validé, ou renvoyé en brouillon si une rubrique est rejetée. */
    public function finalizeDecision(Week $week, User $by): void
    {
        if ($week->status !== 'soumise') {
            self::fail('Le budget n\'est pas en attente de validation.');
        }
        if ($week->lines()->where('decision', 'pending')->exists()) {
            self::fail('Décidez chaque rubrique avant d\'envoyer la décision.');
        }
        $rejected = $week->lines()->where('decision', 'rejected')->exists();
        $week->update(['status' => $rejected ? 'rejetee' : 'validee', 'decided_by' => $by->id, 'decided_at' => now()]);
        Audit::action($rejected ? 'rejected' : 'validated', $week,
            'Budget '.$week->code().($rejected ? ' renvoyé à l\'Office Manager' : ' validé'),
            ['status' => 'soumise'], ['status' => $week->status]);
    }

    public function disburse(Week $week, int $amount, string $date, string $mode, ?string $reference, User $by): Disbursement
    {
        if (! $by->isDg()) {
            self::fail('Seul le Directeur Général enregistre les décaissements.');
        }
        if (! in_array($week->status, ['validee', 'decaissee', 'en_cours'], true)) {
            self::fail('Le budget doit être validé avant tout décaissement.');
        }
        $remaining = $this->summary($week)['remaining_to_disburse'];
        if ($amount < 1 || $amount > $remaining) {
            self::fail('Le montant doit être compris entre 1 F et le reste à décaisser ('.number_format($remaining, 0, ',', ' ').' F).');
        }

        return DB::transaction(function () use ($week, $amount, $date, $mode, $reference, $by) {
            $d = $week->disbursements()->create([
                'amount' => $amount, 'paid_on' => $date, 'mode' => $mode, 'reference' => $reference, 'created_by' => $by->id,
            ]);
            if ($week->status === 'validee') {
                $week->update(['status' => 'decaissee']);
            }
            Audit::action('disbursed', $d, 'Décaissement '.$week->code().' · '.number_format($amount, 0, ',', ' ').' F', null, $d->only(['amount', 'paid_on', 'mode', 'reference']));

            return $d;
        });
    }

    public function confirmReceipt(Disbursement $d, User $by): void
    {
        if ($d->confirmed_at) {
            self::fail('Réception déjà confirmée.');
        }
        DB::transaction(function () use ($d, $by) {
            $d->update(['confirmed_at' => now(), 'confirmed_by' => $by->id]);
            if (in_array($d->week->status, ['validee', 'decaissee'], true)) {
                $d->week->update(['status' => 'en_cours']);
            }
            Audit::action('confirmed', $d, 'Réception des fonds confirmée · '.number_format($d->amount, 0, ',', ' ').' F');
        });
    }

    // ---------------------------------------------------------------- Clôture

    /** Vérifications avant clôture (GC-F11). */
    public function closingChecks(Week $week, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $limit = $today->lessThan($week->ends_on) ? $today : $week->ends_on;
        $checks = [];

        $checks[] = [
            'key' => 'week_over',
            'label' => 'Semaine terminée',
            'detail' => $today->greaterThanOrEqualTo($week->ends_on)
                ? 'Tous les jours de la semaine sont passés.'
                : 'La semaine se termine le '.$week->ends_on->format('d/m/Y').'.',
            'ok' => $today->greaterThanOrEqualTo($week->ends_on),
            'blocking' => true,
            'href' => null,
        ];

        $openTrips = Trip::where('week_id', $week->id)->where('status', 'planned')
            ->whereDate('date', '<=', $limit->toDateString())->count();
        $checks[] = [
            'key' => 'trips', 'label' => 'Courses sans statut',
            'detail' => $openTrips ? "{$openTrips} course(s) planifiée(s) ni réalisée(s) ni reportée(s)." : 'Toutes les courses ont un statut.',
            'ok' => $openTrips === 0, 'blocking' => true, 'href' => '/journee',
        ];

        $targets = $week->targets()->pluck('vehicle_id');
        $elapsed = collect($week->days())->filter(fn ($d) => $d->lessThanOrEqualTo($limit));
        $recorded = TruckDay::where('week_id', $week->id)->get()->map(fn ($d) => $d->vehicle_id.'|'.$d->date->toDateString())->all();
        $missing = 0;
        foreach ($targets as $vid) {
            foreach ($elapsed as $d) {
                if (! in_array($vid.'|'.$d->toDateString(), $recorded, true)) {
                    $missing++;
                }
            }
        }
        $checks[] = [
            'key' => 'truck_days', 'label' => 'Camions sans statut journalier',
            'detail' => $missing ? "{$missing} jour(s)-camion(s) sans statut." : 'Chaque camion a un statut pour chaque jour.',
            'ok' => $missing === 0, 'blocking' => true, 'href' => '/recettes',
        ];

        $noReceipt = Expense::where('week_id', $week->id)->whereNull('receipt_path')->where('receipt_waived', false)->count();
        $checks[] = [
            'key' => 'receipts', 'label' => 'Justificatifs manquants',
            'detail' => $noReceipt ? "{$noReceipt} dépense(s) sans justificatif." : 'Tous les justificatifs sont joints.',
            'ok' => $noReceipt === 0, 'blocking' => true, 'href' => '/journee',
        ];

        $summary = $this->summary($week);
        $checks[] = [
            'key' => 'disbursement', 'label' => 'Décaissement du complément',
            'detail' => $summary['remaining_to_disburse'] > 0
                ? number_format($summary['remaining_to_disburse'], 0, ',', ' ').' F restent à décaisser (non bloquant).'
                : 'Complément entièrement décaissé.',
            'ok' => $summary['remaining_to_disburse'] === 0, 'blocking' => false, 'href' => '/validation',
        ];

        return $checks;
    }

    public function prepareClosing(Week $week, User $by, ?CarbonImmutable $today = null): void
    {
        if (! in_array($week->status, ['validee', 'decaissee', 'en_cours'], true)) {
            self::fail('Seule une semaine en cours peut être préparée pour la clôture.');
        }
        $blocking = collect($this->closingChecks($week, $today))->filter(fn ($c) => $c['blocking'] && ! $c['ok']);
        if ($blocking->isNotEmpty()) {
            self::fail('Points bloquants : '.$blocking->pluck('label')->implode(', ').'.');
        }
        $week->update(['status' => 'en_cloture', 'closing_prepared_by' => $by->id, 'closing_prepared_at' => now()]);
        Audit::action('updated', $week, 'Préparation de clôture '.$week->code(), ['status' => 'en_cours'], ['status' => 'en_cloture']);
    }

    public function sendBack(Week $week, User $by): void
    {
        if ($week->status !== 'en_cloture') {
            self::fail('La semaine n\'est pas en clôture.');
        }
        $week->update(['status' => 'en_cours']);
        Audit::action('updated', $week, 'Clôture '.$week->code().' renvoyée à l\'Office Manager', ['status' => 'en_cloture'], ['status' => 'en_cours']);
    }

    public function close(Week $week, ?string $comment, User $by): void
    {
        if (! $by->isDg()) {
            self::fail('Seul le Directeur Général valide la clôture.');
        }
        if ($week->status !== 'en_cloture') {
            self::fail('La préparation de clôture doit d\'abord être lancée par l\'Office Manager.');
        }
        $summary = $this->summary($week);
        $hasDeficit = collect($summary['lines'])->contains(fn ($l) => $l['reliquat'] < 0);
        if ($hasDeficit && trim((string) $comment) === '') {
            self::fail('Une rubrique est en dépassement : votre commentaire est obligatoire.');
        }

        DB::transaction(function () use ($week, $comment, $by, $summary) {
            $week->update(['status' => 'cloturee', 'closed_by' => $by->id, 'closed_at' => now(), 'closing_comment' => $comment]);
            Audit::action('closed', $week, 'Clôture '.$week->code().' · reliquat '.number_format($summary['global_reliquat'], 0, ',', ' ').' F',
                ['status' => 'en_cloture'], ['status' => 'cloturee', 'commentaire' => $comment]);
            if ($next = $week->next()) {
                $this->applyCarryover($week, $next);
            }
        });
    }

    public function reopen(Week $week, string $reason, User $by): void
    {
        if (! $by->isDg()) {
            self::fail('Seul le Directeur Général peut rouvrir une semaine.');
        }
        if (! $week->isClosed()) {
            self::fail('La semaine n\'est pas clôturée.');
        }
        if (trim($reason) === '') {
            self::fail('Le motif de réouverture est obligatoire.');
        }
        $week->update(['status' => 'en_cours', 'closed_at' => null, 'closed_by' => null]);
        Audit::action('reopened', $week, 'Réouverture '.$week->code().' · '.$reason, ['status' => 'cloturee'], ['status' => 'en_cours', 'motif' => $reason]);
    }

    /** Une dépense ne peut être imputée qu'à une rubrique validée d'une semaine en cours. */
    public function assertCanSpend(Week $week, ?BudgetLine $line = null): void
    {
        if (! $week->isSpendable()) {
            self::fail('La semaine '.$week->code().' n\'accepte pas de dépense ('.Week::STATUSES[$week->status].').');
        }
        if ($line && ! $line->isValidated()) {
            self::fail('La rubrique « '.$line->label.' » n\'est pas validée : aucune dépense ne peut y être imputée.');
        }
    }
}
