<?php

namespace Tests\Unit;

use App\Domain\AllowanceRule;
use App\Domain\BudgetMath;
use App\Domain\LoanSchedule;
use App\Domain\RevenueMath;
use App\Domain\TripCost;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Règles de calcul du cahier des charges, testées sans base de données.
 */
class DomainRulesTest extends TestCase
{
    public function test_cas_de_reference_des_recettes(): void
    {
        // Cas de référence du cahier des charges : ajusté 7 200 000, recettes 5 445 000.
        $this->assertSame(75.63, RevenueMath::rate(5445000, 7200000));
        $this->assertSame(-1755000, 5445000 - 7200000);
    }

    public function test_objectif_ajuste_selon_les_statuts(): void
    {
        // 900 000 attendus → 150 000 par jour. Panne, panne, journée, journée = 4 × 150 000.
        $r = RevenueMath::summarize(900000, [
            ['status' => 'P', 'amount' => 0],
            ['status' => 'P', 'amount' => 0],
            ['status' => 'T', 'amount' => 150000],
            ['status' => 'T', 'amount' => 150000],
        ]);
        $this->assertSame(600000, $r['adjusted']);
        $this->assertSame(300000, $r['realized']);
        $this->assertSame(-300000, $r['gap']);
        $this->assertSame(50.0, $r['rate']);
        $this->assertSame(2, $r['counts']['P']);
    }

    public function test_demi_journee_affecte_et_ferie(): void
    {
        $r = RevenueMath::summarize(900000, [
            ['status' => 'D', 'amount' => 75000],
            ['status' => 'A', 'amount' => 0],
            ['status' => 'F', 'amount' => 0],
        ]);
        $this->assertSame(75000, $r['adjusted']);
        $this->assertSame(100.0, $r['rate']);
    }

    public function test_statut_inconnu_refuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RevenueMath::summarize(900000, [['status' => 'X', 'amount' => 0]]);
    }

    public function test_evolution_et_points(): void
    {
        $this->assertSame(-7.4, RevenueMath::evolution(5445000, 5880000));
        $this->assertNull(RevenueMath::evolution(10, 0));
        $this->assertSame(-5.39, RevenueMath::pointsDelta(75.63, 81.02));
    }

    public function test_complement_et_reliquats(): void
    {
        // Reliquat positif : il réduit le complément.
        $this->assertSame(5830000, BudgetMath::complement(5920000, 90000));
        // Déficit : il s'ajoute.
        $this->assertSame(5170000, BudgetMath::complement(5000000, -170000));
        // Reliquat supérieur au budget : aucun décaissement.
        $this->assertSame(0, BudgetMath::complement(100000, 250000));

        $this->assertSame(5090000, BudgetMath::availableFunds(90000, 5000000));
        $this->assertSame(-120000, BudgetMath::lineReliquat(1000000, 1120000));
        $this->assertSame(428500, BudgetMath::globalReliquat(5920000, 5491500));
        $this->assertSame(830000, BudgetMath::remainingToDisburse(5830000, 5000000));
        $this->assertSame(0, BudgetMath::remainingToDisburse(5830000, 6000000));
        $this->assertSame(112.0, BudgetMath::consumptionRate(1120000, 1000000));
        $this->assertNull(BudgetMath::consumptionRate(10, 0));
    }

    public function test_cout_reel_d_une_course(): void
    {
        $fees = [['label' => 'Péage', 'amount' => 2000], ['label' => 'Pesage', 'amount' => 3000], ['label' => 'Taxe carrière', 'amount' => '5000']];
        $this->assertSame(45000, TripCost::actual($fees, 35000));
        $this->assertSame(25.0, TripCost::overrunPercent(25000, 20000));
        $this->assertTrue(TripCost::isOverrun(25000, 20000, 20));
        $this->assertFalse(TripCost::isOverrun(24000, 20000, 20)); // exactement +20 % : pas d'alerte
        $this->assertTrue(TripCost::fuelNeedsReason(34000, 30000));
        $this->assertFalse(TripCost::fuelNeedsReason(30000, 30000));
    }

    public function test_forfait_approvisionnement(): void
    {
        $this->assertSame(['kind' => 'full', 'amount' => 10000], AllowanceRule::propose(3, 3, 10000, 5000));
        $this->assertSame(['kind' => 'half', 'amount' => 5000], AllowanceRule::propose(2, 3, 10000, 5000));
        $this->assertSame(['kind' => null, 'amount' => 0], AllowanceRule::propose(0, 3, 10000, 5000));
    }

    public function test_echeancier_bancaire(): void
    {
        // 48 mensualités de 1 050 000 à partir de janvier 2025, prélevées le 10.
        $loan = new LoanSchedule('2025-01', 48, 1050000, 10);
        $this->assertSame('2028-12', $loan->lastPeriod());
        $this->assertSame(50400000, $loan->totalDue());

        $paid = [];
        for ($i = 0; $i < 23; $i++) {
            $paid[] = LoanSchedule::period(LoanSchedule::index('2025-01') + $i);
        }
        $this->assertSame(23, $loan->paidCount($paid));
        $this->assertSame(26250000, $loan->remaining($paid));

        $today = new DateTimeImmutable('2026-12-11');
        $this->assertSame('late', $loan->status('2026-12', $paid, $today));
        $this->assertSame('due', $loan->status('2026-12', $paid, new DateTimeImmutable('2026-12-10')));
        $this->assertSame(['2026-12'], $loan->overduePeriods($paid, $today));

        $paid[] = '2026-12';
        $this->assertSame('paid', $loan->status('2026-12', $paid, $today));
        $this->assertSame(25200000, $loan->remaining($paid));
        $this->assertSame(['2027-01', '2027-02'], $loan->nextUnpaid($paid, 2));
        $this->assertNull($loan->status('2024-12', $paid, $today));
        // Une période hors échéancier ou en double ne réduit pas le reste à payer.
        $this->assertSame(25200000, $loan->remaining(array_merge($paid, ['2026-12', '2030-01'])));
    }

    public function test_pret_solde(): void
    {
        $loan = new LoanSchedule('2023-01', 2, 1000000, 10);
        $this->assertFalse($loan->isSettled(['2023-01']));
        $this->assertTrue($loan->isSettled(['2023-01', '2023-02']));
        $this->assertSame(0, $loan->remaining(['2023-01', '2023-02']));
        $this->assertSame([], $loan->nextUnpaid(['2023-01', '2023-02']));
    }
}
