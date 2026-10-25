<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Form\Model;

/**
 * How long stored form submissions are kept ("3 months" by default, the
 * period every template form's privacy note promises).
 *
 * Calendar units count on the calendar: 3 months before 25 October is
 * 25 July. A day that the target month lacks is clamped to its last day
 * (31 May − 3 months = 28/29 February), so a period never reaches into the
 * month after the target, which PHP's own "-3 months" would do (3 March).
 */
final readonly class RetentionPeriod
{
    public const int MAX_AMOUNT = 3650;

    private const string PATTERN = '/^\s*(\d+)\s*([a-z]+)\s*$/i';
    private const string ISO_PATTERN = '/^\s*P(\d+)([DWMY])\s*$/i';

    public function __construct(
        public int $amount,
        public RetentionUnit $unit,
    ) {
        if ($amount < 1 || $amount > self::MAX_AMOUNT) {
            throw new \InvalidArgumentException(sprintf('A retention period needs a whole number from 1 to %d, got %d.', self::MAX_AMOUNT, $amount), 1792100101);
        }
    }

    public static function default(): self
    {
        return new self(3, RetentionUnit::Months);
    }

    /**
     * "3 months", "3months", "3m", "90 days", "90d", "12w", "1 year", or an
     * ISO 8601 duration with one unit ("P3M", "P90D").
     */
    public static function fromString(string $value): self
    {
        if (preg_match(self::ISO_PATTERN, $value, $match) === 1 || preg_match(self::PATTERN, $value, $match) === 1) {
            $unit = RetentionUnit::fromToken($match[2]);
            if ($unit !== null) {
                return new self((int)$match[1], $unit);
            }
        }

        throw new \InvalidArgumentException(sprintf('"%s" is not a retention period. Use a number and a unit, e.g. "3 months", "90 days", "12 weeks" or "1 year".', $value), 1792100102);
    }

    /**
     * Submissions created before this moment are older than the period.
     */
    public function cutoff(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return match ($this->unit) {
            RetentionUnit::Days => $now->sub(new \DateInterval('P' . $this->amount . 'D')),
            RetentionUnit::Weeks => $now->sub(new \DateInterval('P' . ($this->amount * 7) . 'D')),
            RetentionUnit::Months => self::subtractMonths($now, $this->amount),
            RetentionUnit::Years => self::subtractMonths($now, $this->amount * 12),
        };
    }

    /** "3 months", "1 day". */
    public function describe(): string
    {
        return $this->amount . ' ' . ($this->amount === 1 ? $this->unit->singular() : $this->unit->value);
    }

    private static function subtractMonths(\DateTimeImmutable $now, int $months): \DateTimeImmutable
    {
        $index = (int)$now->format('Y') * 12 + (int)$now->format('n') - 1 - $months;
        $year = intdiv($index, 12);
        $month = $index % 12 + 1;
        $lastDay = (int)$now->setDate($year, $month, 1)->format('t');

        return $now->setDate($year, $month, min((int)$now->format('j'), $lastDay));
    }
}
