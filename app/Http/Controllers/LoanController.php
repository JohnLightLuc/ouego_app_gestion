<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Vehicle;
use App\Services\WeekService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Financement bancaire des véhicules : une mensualité fixe par véhicule ;
 * chaque versement réduit le reste à payer.
 */
class LoanController extends Controller
{
    public function index(Request $request)
    {
        $today = CarbonImmutable::today();
        $month = (string) $request->query('mois', $today->format('Y-m'));
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = $today->format('Y-m');
        }

        $loans = Loan::with('vehicle', 'payments')->get()->map(function (Loan $loan) use ($month, $today) {
            $schedule = $loan->schedule();
            $paid = $loan->paidPeriods();
            $count = $schedule->paidCount($paid);
            $status = $schedule->status($month, $paid, $today);
            $payment = $loan->payments->firstWhere('period', $month);

            return [
                'id' => $loan->id,
                'vehicle' => $loan->vehicle->plate,
                'vehicle_type' => $loan->vehicle->type.' · '.mb_strtolower(Vehicle::MODES[$loan->vehicle->mode]),
                'bank' => $loan->bank,
                'contract_no' => $loan->contract_no,
                'financed' => $loan->financed_amount,
                'monthly' => $loan->monthly_amount,
                'months' => $loan->months,
                'paid_count' => $count,
                'repaid' => $schedule->repaid($paid),
                'total_due' => $schedule->totalDue(),
                'remaining' => $schedule->remaining($paid),
                'settled' => $schedule->isSettled($paid),
                'first_period' => $loan->first_period,
                'last_period' => $schedule->lastPeriod(),
                'due_day' => $loan->due_day,
                'month_status' => $status,
                'month_due_date' => $status ? $schedule->dueDate($month)->format('d/m/Y') : null,
                'month_payment' => $payment ? ['paid_on' => $payment->paid_on->format('d/m/Y'), 'mode' => $payment->mode, 'reference' => $payment->reference] : null,
                'overdue' => $schedule->overduePeriods($paid, $today),
                'next' => array_map(fn ($p) => ['period' => $p, 'date' => $schedule->dueDate($p)->format('d/m/Y')], $schedule->nextUnpaid($paid, 3)),
                'history' => $loan->payments->take(8)->map(fn (LoanPayment $p) => [
                    'period' => $p->period, 'paid_on' => $p->paid_on->format('d/m/Y'), 'amount' => $p->amount, 'mode' => $p->mode,
                    'reference' => $p->reference, 'receipt' => $p->receipt_path ? '/storage/'.$p->receipt_path : null,
                ])->values(),
            ];
        })->sortBy('vehicle')->values();

        return Inertia::render('Loans', [
            'month' => $month,
            'monthLabel' => ucfirst(CarbonImmutable::parse($month.'-01')->isoFormat('MMMM YYYY')),
            'loans' => $loans,
            'vehicles' => Vehicle::active()->orderBy('plate')->get(['id', 'plate', 'type']),
            'modes' => LoanPayment::MODES,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')],
            'bank' => ['required', 'string', 'max:120'],
            'contract_no' => ['required', 'string', 'max:60', 'unique:loans,contract_no'],
            'financed_amount' => ['required', 'integer', 'min:1'],
            'monthly_amount' => ['required', 'integer', 'min:1'],
            'months' => ['required', 'integer', 'min:1', 'max:240'],
            'first_period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'due_day' => ['required', 'integer', 'min:1', 'max:28'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['first_period.regex' => 'Première échéance au format AAAA-MM.']);

        if ($data['monthly_amount'] * $data['months'] < $data['financed_amount']) {
            WeekService::fail('Le total des mensualités est inférieur au montant financé.');
        }
        $loan = Loan::create($data);

        return $this->done('Financement créé pour '.$loan->vehicle->plate.' : '.$loan->months.' mensualités de '.self::money($loan->monthly_amount).'.');
    }

    public function pay(Request $request, Loan $loan)
    {
        $data = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'paid_on' => ['required', 'date'],
            'mode' => ['required', Rule::in(LoanPayment::MODES)],
            'reference' => ['required', 'string', 'max:80'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], ['reference.required' => 'La référence bancaire est obligatoire.']);

        $schedule = $loan->schedule();
        if (! $schedule->covers($data['period'])) {
            WeekService::fail('Cette période ne fait pas partie de l\'échéancier du contrat.');
        }
        if ($loan->payments()->where('period', $data['period'])->exists()) {
            WeekService::fail('La mensualité de cette période est déjà enregistrée.');
        }

        $loan->payments()->create([
            'period' => $data['period'],
            'paid_on' => $data['paid_on'],
            'amount' => $loan->monthly_amount,
            'mode' => $data['mode'],
            'reference' => $data['reference'],
            'receipt_path' => $request->hasFile('receipt') ? $request->file('receipt')->store('banque', 'public') : null,
            'created_by' => $request->user()->id,
        ]);
        $loan->load('payments');
        $remaining = $loan->remaining();

        return $this->done('Versement de '.self::money($loan->monthly_amount).' enregistré pour '.$loan->vehicle->plate
            .' · reste à payer '.($remaining > 0 ? self::money($remaining) : '0 F, prêt soldé').'.');
    }
}
