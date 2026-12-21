<?php

namespace Tests\Unit;

use App\Support\EthiopianDate;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EthiopianDateTest extends TestCase
{
    public static function knownDates(): array
    {
        return [
            'new year 2017' => ['2024-09-11', [2017, 1, 1]],
            'new year after a 6-day Pagume' => ['2023-09-12', [2016, 1, 1]],
            'Pagume day 6 in a leap year' => ['2023-09-11', [2015, 13, 6]],
            'Pagume day 5' => ['2024-09-10', [2016, 13, 5]],
            'new year 2018' => ['2025-09-11', [2018, 1, 1]],
            'new year 2019' => ['2026-09-11', [2019, 1, 1]],
            'a day in December 2026' => ['2026-12-21', [2019, 4, 12]],
            'Ethiopian Christmas' => ['2027-01-07', [2019, 4, 29]],
            'Epiphany' => ['2027-01-19', [2019, 5, 11]],
            'start of 2000' => ['2000-01-01', [1992, 4, 22]],
        ];
    }

    #[DataProvider('knownDates')]
    public function test_gregorian_to_ethiopian(string $gregorian, array $expected): void
    {
        $result = EthiopianDate::fromGregorian(new DateTimeImmutable($gregorian));

        $this->assertSame($expected, [$result['year'], $result['month'], $result['day']]);
    }

    #[DataProvider('knownDates')]
    public function test_ethiopian_to_gregorian(string $gregorian, array $ethiopian): void
    {
        $date = EthiopianDate::toGregorian(...$ethiopian);

        $this->assertSame($gregorian, $date->format('Y-m-d'));
    }

    public function test_every_day_for_55_years_round_trips(): void
    {
        $start = new DateTimeImmutable('1990-01-01');
        $failures = [];

        for ($i = 0; $i < 20000; $i++) {
            $day = $start->modify("+{$i} days");
            $ethiopian = EthiopianDate::fromGregorian($day);
            $back = EthiopianDate::toGregorian($ethiopian['year'], $ethiopian['month'], $ethiopian['day']);

            if ($back->format('Y-m-d') !== $day->format('Y-m-d')) {
                $failures[] = $day->format('Y-m-d');
            }
        }

        $this->assertSame([], $failures);
    }

    public function test_formatting(): void
    {
        $date = new DateTimeImmutable('2026-12-21');

        $this->assertSame('12 Tahsas 2019', EthiopianDate::format($date));
        $this->assertSame('21 Dec 2026 (12 Tahsas 2019 E.C.)', EthiopianDate::both($date));
        $this->assertSame('-', EthiopianDate::both(null));
    }

    public function test_invalid_ethiopian_dates_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        // 2018 is not a leap year, so Pagume has only 5 days.
        EthiopianDate::toGregorian(2018, 13, 6);
    }
}