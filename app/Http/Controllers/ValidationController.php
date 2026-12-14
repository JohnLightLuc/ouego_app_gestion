<?php

namespace App\Http\Controllers;

use App\Models\BudgetLine;
use App\Models\Disbursement;
use App\Models\Week;
use App\Services\WeekService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Validation du budget et décaissement par le Directeur Général (GC-F06). */
class ValidationController extends Controller
{
    public function show(Request $request, WeekService $weeks)
    {
        $week = $request->filled('week')
            ? $this->week($request)
            : (Week::where('status', 'soumise')->orderBy('starts_on')->first() ?? $this->week($request));

        $history = Week::with('disbursements')->orderByDesc('starts_on')->limit(8)->get()->map(function (Week $w) use ($weeks) {
            $s = $weeks->summary($w);

            return ['id' => $w->id, 'code' => $w->code(), 'complement' => $s['complement'], 'disbursed' => $s['disbursed'], 'status' => Week::STATUSES[$w->status]];
        });

        if (! $week) {
            return Inertia::render('Validation', ['week' => null, 'history' => $history]);
        }

        return Inertia::render('Validation', [
            'week' => $week->toOption() + [
                'submitted_at' => $week->submitted_at?->format('d/m/Y à H:i'),
                'submitter' => $week->submitter?->name,
                'self_submitted' => $week->submitted_by === $request->user()->id,
                'can_decide' => $week->status === 'soumise',
                'can_disburse' => in_array($week->status, ['validee', 'decaissee', 'en_cours'], true),
            ],
            'summary' => $weeks->summary($week),
            'disbursements' => $week->disbursements()->get()->map(fn (Disbursement $d) => [
                'id' => $d->id, 'amount' => $d->amount, 'paid_on' => $d->paid_on->format('d/m/Y'), 'mode' => $d->mode,
                'reference' => $d->reference, 'confirmed' => (bool) $d->confirmed_at,
            ]),
            'modes' => Disbursement::MODES,
            'pendingWeeks' => Week::where('status', 'soumise')->get()->map->toOption(),
            'history' => $history,
        ]);
    }

    public function decide(Request $request, BudgetLine $line, WeekService $weeks)
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['validated', 'adjusted', 'rejected'])],
            'amount' => ['nullable', 'integer', 'min:0'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $weeks->decideLine($line, $data['decision'], $data['amount'] ?? null, $data['reason'] ?? null, $request->user());

        return $this->done('Rubrique « '.$line->label.' » : '.mb_strtolower(BudgetLine::DECISIONS[$data['decision']]).'.');
    }

    public function finalize(Request $request, Week $week, WeekService $weeks)
    {
        $weeks->finalizeDecision($week, $request->user());

        return $this->done($week->fresh()->status === 'validee'
            ? 'Budget '.$week->code().' validé. L\'Office Manager est notifiée.'
            : 'Budget '.$week->code().' renvoyé à l\'Office Manager avec les motifs de rejet.');
    }

    public function disburse(Request $request, Week $week, WeekService $weeks)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'paid_on' => ['required', 'date'],
            'mode' => ['required', Rule::in(Disbursement::MODES)],
            'reference' => ['nullable', 'string', 'max:80'],
        ]);
        $weeks->disburse($week, $data['amount'], $data['paid_on'], $data['mode'], $data['reference'] ?? null, $request->user());

        return $this->done('Décaissement de '.self::money($data['amount']).' enregistré · en attente de confirmation de réception.');
    }
}
