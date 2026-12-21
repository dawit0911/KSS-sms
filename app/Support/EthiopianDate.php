<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

final class EthiopianDate
{
    /** Fixed day number of 1 Meskerem 1 E.C. */
    private const EPOCH = 2796;

    public const MONTHS = [
        1 => 'Meskerem', 2 => 'Tikimt', 3 => 'Hidar', 4 => 'Tahsas',
        5 => 'Tir', 6 => 'Yekatit', 7 => 'Megabit', 8 => 'Miazia',
        9 => 'Ginbot', 10 => 'Sene', 11 => 'Hamle', 12 => 'Nehase',
        13 => 'Pagume',
    ];

    /** @return array{year: int, month: int, day: int} */
    public static function fromGregorian(DateTimeInterface $date): array
    {
        $fixed = self::fixedFromGregorian(
            (int) $date->format('Y'),
            (int) $date->format('n'),
            (int) $date->format('j'),
        );

        $year = intdiv(4 * ($fixed - self::EPOCH) + 1463, 1461);
        $start = self::fixedFromEthiopian($year, 1, 1);
        $month = 1 + intdiv($fixed - $start, 30);
        $day = $fixed + 1 - self::fixedFromEthiopian($year, $month, 1);

        return ['year' => $year, 'month' => $month, 'day' => $day];
    }

    public static function toGregorian(int $year, int $month, int $day): DateTimeImmutable
    {
        if ($month < 1 || $month > 13 || $day < 1 || $day > self::daysInMonth($year, $month)) {
            throw new InvalidArgumentException("Invalid Ethiopian date {$year}-{$month}-{$day}");
        }

        $fixed = self::fixedFromEthiopian($year, $month, $day);

        // Day 1 of the fixed count is 0001-01-01 in the Gregorian calendar.
        return (new DateTimeImmutable('0001-01-01', new DateTimeZone('UTC')))
            ->modify('+'.($fixed - 1).' days');
    }

    /** Every year divisible by 4 after remainder 3 has a 6-day Pagume. */
    public static function isLeapYear(int $year): bool
    {
        return $year % 4 === 3;
    }

    public static function daysInMonth(int $year, int $month): int
    {
        if ($month === 13) {
            return self::isLeapYear($year) ? 6 : 5;
        }

        return 30;
    }

    /** Example: "12 Tahsas 2019" */
    public static function format(DateTimeInterface $date): string
    {
        ['year' => $year, 'month' => $month, 'day' => $day] = self::fromGregorian($date);

        return $day.' '.self::MONTHS[$month].' '.$year;
    }

    /** Example: "21 Dec 2026 (12 Tahsas 2019 E.C.)" */
    public static function both(?DateTimeInterface $date): string
    {
        if ($date === null) {
            return '-';
        }

        return $date->format('j M Y').' ('.self::format($date).' E.C.)';
    }

    private static function fixedFromEthiopian(int $year, int $month, int $day): int
    {
        return self::EPOCH - 1 + 365 * ($year - 1) + intdiv($year, 4) + 30 * ($month - 1) + $day;
    }

    private static function fixedFromGregorian(int $year, int $month, int $day): int
    {
        $previous = $year - 1;
        $daysBefore = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];

        $fixed = 365 * $previous + intdiv($previous, 4) - intdiv($previous, 100) + intdiv($previous, 400)
            + $daysBefore[$month - 1] + $day;

        $leap = ($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0;

        return ($month > 2 && $leap) ? $fixed + 1 : $fixed;
    }
}