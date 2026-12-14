<?php

namespace App\Http\Controllers;

use App\Models\BudgetLine;
use App\Models\Disbursement;
use App\Models\Week;
use App\Services\WeekService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BudgetController extends Controller
{
    public function show(Request $request, WeekService $weeks)
    {
        $week = $this->week($request);
        if (! $week) {
            return Inertia::render('Budget', ['week' => null]);
        }
        $weeks->syncAnnexes($week);

        return Inertia::render('Budget', [
            'week' => $week->toOption() + [
                'editable' => $week->isEditable(),
                'submitted_at' => $week->submitted_at?->format('d/m/Y H:i'),
                'submitter' => $week->submitter?->name,
                'decided_at' => $week->decided_at?->format('d/m/Y H:i'),
                'decider' => $week->decider?->name,
                'closed_at' => $week->closed_at?->format('d/m/Y'),
            ],
            'statuses' => Week::STATUSES,
            'summary' => $weeks->summary($week),
            'supply' => $weeks->supplyTotals($week),
            'officeNeeds' => $week->officeNeeds()->orderByDesc('status')->get()->map(fn ($n) => [
                'label' => $n->label, 'category' => $n->category, 'amount' => $n->amount(), 'status' => $n->status,
            ]),
            'disbursements' => $week->disbursements()->with('confirmer')->get()->map(fn (Disbursement $d) => [
                'id' => $d->id, 'amount' => $d->amount, 'paid_on' => $d->paid_on->format('d/m/Y'), 'mode' => $d->mode,
                'reference' => $d->reference, 'confirmed_at' => $d->confirmed_at?->format('d/m/Y'), 'confirmer' => $d->confirmer?->name,
            ]),
        ]);
    }

    public function propose(Request $request, Week $week, WeekService $weeks)
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:0'],
            'requires_detail' => ['boolean'],
        ]);
        $line = $weeks->proposeLine($week, $data['label'], $data['amount'], $data['requires_detail'] ?? false, $request->user());

        return $this->done('Rubrique « '.$line->label.' » '.($week->isEditable() ? 'ajoutée au budget.' : 'proposée au Directeur Général.'));
    }

    public function updateLine(Request $request, BudgetLine $line)
    {
        if (! $line->week->isEditable()) {
            WeekService::fail('Le budget n\'est plus modifiable.');
        }
        if ($line->isComputed()) {
            WeekService::fail('Ce montant vient de son annexe : modifiez l\'annexe.');
        }
        $data = $request->validate([
            'planned_amount' => ['required', 'integer', 'min:0'],
            'label' => ['sometimes', 'string', 'max:120'],
        ]);
        if ($line->category !== 'custom' && $line->category !== 'autre') {
            unset($data['label']);
        }
        $line->update($data);

        return $this->done('Rubrique « '.$line->label.' » mise à jour.');
    }

    public function destroyLine(BudgetLine $line)
    {
        if (! $line->week->isEditable() || $line->category !== 'custom') {
            WeekService::fail('Seule une rubrique ajoutée d\'un budget en préparation peut être retirée.');
        }
        $line->delete();

        return $this->done('Rubrique retirée.');
    }

    public function submit(Request $request, Week $week, WeekService $weeks)
    {
        $weeks->submit($week, $request->user());

        return $this->done('Budget '.$week->code().' soumis au Directeur Général.');
    }

    public function confirm(Request $request, Disbursement $disbursement, WeekService $weeks)
    {
        $weeks->confirmReceipt($disbursement, $request->user());

        return $this->done('Réception de '.self::money($disbursement->amount).' confirmée : les fonds disponibles sont à jour.');
    }
}
