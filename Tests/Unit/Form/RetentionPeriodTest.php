<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Form\Model\RetentionPeriod;
use Webconsulting\WebconTemplates\Form\Model\RetentionUnit;

final class RetentionPeriodTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int, RetentionUnit}>
     */
    public static function parsableValues(): iterable
    {
        yield 'words' => ['3 months', 3, RetentionUnit::Months];
        yield 'no space' => ['3months', 3, RetentionUnit::Months];
        yield 'short month' => ['3m', 3, RetentionUnit::Months];
        yield 'singular' => ['1 month', 1, RetentionUnit::Months];
        yield 'days' => ['90 days', 90, RetentionUnit::Days];
        yield 'short days' => ['90d', 90, RetentionUnit::Days];
        yield 'weeks' => ['12w', 12, RetentionUnit::Weeks];
        yield 'year' => ['1 year', 1, RetentionUnit::Years];
        yield 'upper case and padding' => ['  6 MONTHS ', 6, RetentionUnit::Months];
        yield 'ISO months' => ['P3M', 3, RetentionUnit::Months];
        yield 'ISO days' => ['p90d', 90, RetentionUnit::Days];
    }

    #[Test]
    #[DataProvider('parsableValues')]
    public function parsesNumberAndUnit(string $value, int $amount, RetentionUnit $unit): void
    {
        $period = RetentionPeriod::fromString($value);

        self::assertSame($amount, $period->amount);
        self::assertSame($unit, $period->unit);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty' => [''];
        yield 'no unit' => ['3'];
        yield 'unknown unit' => ['3 fortnights'];
        yield 'negative' => ['-3 months'];
        yield 'zero' => ['0 days'];
        yield 'fraction' => ['1.5 months'];
        yield 'relative date' => ['last tuesday'];
        yield 'too long' => ['3651 days'];
        yield 'ISO with two units' => ['P1Y2M'];
    }

    #[Test]
    #[DataProvider('invalidValues')]
    public function rejectsWhatIsNoPeriod(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        RetentionPeriod::fromString($value);
    }

    #[Test]
    public function theDefaultIsThreeMonths(): void
    {
        self::assertSame('3 months', RetentionPeriod::default()->describe());
        self::assertSame('1 day', (new RetentionPeriod(1, RetentionUnit::Days))->describe());
    }

    /**
     * @return iterable<string, array{string, RetentionPeriod, string}>
     */
    public static function cutoffs(): iterable
    {
        yield 'three months, same day' => ['2026-10-25 14:30:00', new RetentionPeriod(3, RetentionUnit::Months), '2026-07-25 14:30:00'];
        yield 'over the year boundary' => ['2026-02-10 08:00:00', new RetentionPeriod(3, RetentionUnit::Months), '2025-11-10 08:00:00'];
        yield 'end of month clamps to February' => ['2026-05-31 12:00:00', new RetentionPeriod(3, RetentionUnit::Months), '2026-02-28 12:00:00'];
        yield 'leap year February' => ['2028-05-31 12:00:00', new RetentionPeriod(3, RetentionUnit::Months), '2028-02-29 12:00:00'];
        yield 'twelve months is a year' => ['2026-10-25 00:00:00', new RetentionPeriod(12, RetentionUnit::Months), '2025-10-25 00:00:00'];
        yield 'one year from 29 February' => ['2028-02-29 09:00:00', new RetentionPeriod(1, RetentionUnit::Years), '2027-02-28 09:00:00'];
        yield 'ninety days' => ['2026-10-25 14:30:00', new RetentionPeriod(90, RetentionUnit::Days), '2026-07-27 14:30:00'];
        yield 'two weeks' => ['2026-10-25 14:30:00', new RetentionPeriod(2, RetentionUnit::Weeks), '2026-10-11 14:30:00'];
        yield 'many months' => ['2026-10-25 14:30:00', new RetentionPeriod(30, RetentionUnit::Months), '2024-04-25 14:30:00'];
    }

    #[Test]
    #[DataProvider('cutoffs')]
    public function cutoffCountsOnTheCalendar(string $now, RetentionPeriod $period, string $expected): void
    {
        $timezone = new \DateTimeZone('Europe/Vienna');
        $cutoff = $period->cutoff(new \DateTimeImmutable($now, $timezone));

        self::assertSame($expected, $cutoff->format('Y-m-d H:i:s'));
        self::assertSame('Europe/Vienna', $cutoff->getTimezone()->getName());
    }

    #[Test]
    public function dayPeriodsKeepTheWallClockOverDaylightSavingTime(): void
    {
        // 25 October 2026 is the day Vienna leaves summer time.
        $cutoff = (new RetentionPeriod(1, RetentionUnit::Days))->cutoff(new \DateTimeImmutable('2026-10-26 10:00:00', new \DateTimeZone('Europe/Vienna')));

        self::assertSame('2026-10-25 10:00:00', $cutoff->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function amountsOutsideTheRangeAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RetentionPeriod(0, RetentionUnit::Months);
    }
}
