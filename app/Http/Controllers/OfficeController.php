<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\OfficeNeed;
use App\Models\Week;
use App\Services\WeekService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Annexe du bureau : besoins budgétés et dépenses réelles (GC-F05). */
class OfficeController extends Controller
{
    public function show(Request $request, WeekService $weeks)
    {
        $week = $this->week($request);
        if (! $week) {
            return Inertia::render('Office', ['week' => null]);
        }
        $weeks->syncAnnexes($week);
        $line = $week->lines()->where('category', 'bureau')->first();
        $needs = $week->officeNeeds()->with('expenses')->orderBy('id')->get();
        $expenses = $line ? Expense::with('need')->where('budget_line_id', $line->id)->orderByDesc('date')->orderByDesc('id')->get() : collect();

        return Inertia::render('Office', [
            'week' => $week->toOption() + ['editable' => $week->isEditable(), 'spendable' => $week->isSpendable()],
            'line' => $line ? [
                'id' => $line->id, 'planned' => $line->planned_amount, 'validated' => $line->isValidated() ? $line->validated_amount : null,
                'decision' => $line->decision, 'reason' => $line->decision_reason,
            ] : null,
            'needs' => $needs->map(fn (OfficeNeed $n) => [
                'id' => $n->id, 'label' => $n->label, 'category' => $n->category, 'quantity' => $n->quantity,
                'unit_price' => $n->unit_price, 'amount' => $n->amount(), 'priority' => $n->priority, 'status' => $n->status,
                'spent' => (int) $n->expenses->sum('amount'),
            ]),
            'expenses' => $expenses->map(fn (Expense $e) => [
                'id' => $e->id, 'date' => $e->date->format('d/m'), 'label' => $e->label, 'need' => $e->need?->label,
                'amount' => $e->amount, 'receipt' => $e->receipt_path ? '/storage/'.$e->receipt_path : null, 'waived' => $e->receipt_waived,
            ]),
            'categories' => OfficeNeed::CATEGORIES,
            'priorities' => OfficeNeed::PRIORITIES,
            'hasPrevious' => (bool) $week->previous(),
        ]);
    }

    public function store(Request $request, Week $week, WeekService $weeks)
    {
        $this->assertEditable($week);
        $week->officeNeeds()->create($this->validated($request));
        $weeks->syncAnnexes($week);

        return $this->done('Besoin ajouté à l\'annexe du bureau.');
    }

    public function update(Request $request, OfficeNeed $need, WeekService $weeks)
    {
        $this->assertEditable($need->week);
        $need->update($this->validated($request, partial: true));
        $weeks->syncAnnexes($need->week);

        return $this->done('Besoin mis à jour.');
    }

    public function destroy(OfficeNeed $need, WeekService $weeks)
    {
        $this->assertEditable($need->week);
        $week = $need->week;
        $need->delete();
        $weeks->syncAnnexes($week);

        return $this->done('Besoin retiré.');
    }

    /** Reprend les besoins récurrents de la semaine précédente. */
    public function duplicate(Week $week, WeekService $weeks)
    {
        $this->assertEditable($week);
        $previous = $week->previous();
        if (! $previous) {
            WeekService::fail('Aucune semaine précédente.');
        }
        $existing = $week->officeNeeds()->pluck('label')->map(fn ($l) => mb_strtolower($l))->all();
        $count = 0;
        foreach ($previous->officeNeeds as $need) {
            if (in_array(mb_strtolower($need->label), $existing, true)) {
                continue;
            }
            $week->officeNeeds()->create($need->only(['label', 'category', 'quantity', 'unit_price', 'priority']) + ['status' => 'planned']);
            $count++;
        }
        $weeks->syncAnnexes($week);

        return $this->done($count.' besoin(s) repris de '.$previous->code().'.');
    }

    private function assertEditable(Week $week): void
    {
        if (! $week->isEditable()) {
            WeekService::fail('L\'annexe du bureau n\'est plus modifiable : le budget est soumis.');
        }
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'label' => [$req, 'string', 'max:120'],
            'category' => [$req, Rule::in(OfficeNeed::CATEGORIES)],
            'quantity' => [$req, 'integer', 'min:1'],
            'unit_price' => [$req, 'integer', 'min:0'],
            'priority' => [$req, Rule::in(array_keys(OfficeNeed::PRIORITIES))],
            'status' => ['sometimes', Rule::in(['planned', 'deferred'])],
        ]);
    }
}
