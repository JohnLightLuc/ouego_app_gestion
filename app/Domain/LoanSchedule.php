<?php

namespace App\Domain;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Échéancier d'un financement bancaire de véhicule : une mensualité fixe par mois,
 * de la première échéance à la dernière. Chaque versement réduit le reste à payer.
 * Les périodes sont au format « AAAA-MM ».
 */
final class LoanSchedule
{
    public function __construct(
        public readonly string $firstPeriod,
        public readonly int $months,
        public readonly int $monthlyAmount,
        public readonly int $dueDay,
    ) {
        if ($months < 1 || $monthlyAmount < 1 || $dueDay < 1 || $dueDay > 28) {
            throw new InvalidArgumentException('Échéancier invalide.');
        }
        self::index($firstPeriod);
    }

    public static function index(string $period): int
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $period, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) {
            throw new InvalidArgumentException("Période invalide : {$period}");
        }

        return (int) $m[1] * 12 + (int) $m[2] - 1;
    }

    public static function period(int $index): string
    {
        return sprintf('%04d-%02d', intdiv($index, 12), $index % 12 + 1);
    }

    public function lastPeriod(): string
    {
        return self::period(self::index($this->firstPeriod) + $this->months - 1);
    }

    public function totalDue(): int
    {
        return $this->monthlyAmount * $this->months;
    }

    public function covers(string $period): bool
    {
        $i = self::index($period);

        return $i >= self::index($this->firstPeriod) && $i <= self::index($this->lastPeriod());
    }

    /** @param  string[]  $paidPeriods */
    public function paidCount(array $paidPeriods): int
    {
        return count(array_filter(array_unique($paidPeriods), fn ($p) => $this->covers($p)));
    }

    /** @param  string[]  $paidPeriods */
    public function repaid(array $paidPeriods): int
    {
        return $this->paidCount($paidPeriods) * $this->monthlyAmount;
    }

    /** @param  string[]  $paidPeriods */
    public function remaining(array $paidPeriods): int
    {
        return $this->totalDue() - $this->repaid($paidPeriods);
    }

    /** @param  string[]  $paidPeriods */
    public function isSettled(array $paidPeriods): bool
    {
        return $this->paidCount($paidPeriods) >= $this->months;
    }

    public function dueDate(string $period): DateTimeImmutable
    {
        return new DateTimeImmutable($period.'-'.sprintf('%02d', $this->dueDay));
    }

    /**
     * Statut de l'échéance d'une période : paid, late (date dépassée), due (à venir), ou null hors échéancier.
     *
     * @param  string[]  $paidPeriods
     */
    public function status(string $period, array $paidPeriods, DateTimeInterface $today): ?string
    {
        if (! $this->covers($period)) {
            return null;
        }
        if (in_array($period, $paidPeriods, true)) {
            return 'paid';
        }

        return $today->format('Y-m-d') > $this->dueDate($period)->format('Y-m-d') ? 'late' : 'due';
    }

    /**
     * Échéances échues et non payées à la date donnée.
     *
     * @param  string[]  $paidPeriods
     * @return string[]
     */
    public function overduePeriods(array $paidPeriods, DateTimeInterface $today): array
    {
        $out = [];
        $current = self::index($today->format('Y-m'));
        for ($i = self::index($this->firstPeriod); $i <= min($current, self::index($this->lastPeriod())); $i++) {
            $p = self::period($i);
            if ($this->status($p, $paidPeriods, $today) === 'late') {
                $out[] = $p;
            }
        }

        return $out;
    }

    /**
     * Prochaines échéances non payées, dans l'ordre.
     *
     * @param  string[]  $paidPeriods
     * @return string[]
     */
    public function nextUnpaid(array $paidPeriods, int $limit = 3): array
    {
        $out = [];
        for ($i = self::index($this->firstPeriod); $i <= self::index($this->lastPeriod()) && count($out) < $limit; $i++) {
            $p = self::period($i);
            if (! in_array($p, $paidPeriods, true)) {
                $out[] = $p;
            }
        }

        return $out;
    }
}
