<?php

declare(strict_types=1);

namespace Creatik\Manticore\Functions;

/**
 * Manticore date and time expression helpers.
 *
 * @see https://manual.manticoresearch.com/Functions/Date_and_time_functions
 */
final class DateTime
{
    /**
     * Current Unix timestamp.
     */
    public static function now(): string
    {
        return 'NOW()';
    }

    /**
     * Current local time.
     */
    public static function curTime(): string
    {
        return 'CURTIME()';
    }

    /**
     * Current local date.
     */
    public static function curDate(): string
    {
        return 'CURDATE()';
    }

    /**
     * Current time in UTC.
     */
    public static function utcTime(): string
    {
        return 'UTC_TIME()';
    }

    /**
     * Current date and time in UTC.
     */
    public static function utcTimestamp(): string
    {
        return 'UTC_TIMESTAMP()';
    }

    /**
     * Second from a timestamp.
     */
    public static function second(string|int|float $timestamp): string
    {
        return 'SECOND('.Expression::arg($timestamp).')';
    }

    /**
     * Minute from a timestamp.
     */
    public static function minute(string|int|float $timestamp): string
    {
        return 'MINUTE('.Expression::arg($timestamp).')';
    }

    /**
     * Hour from a timestamp.
     */
    public static function hour(string|int|float $timestamp): string
    {
        return 'HOUR('.Expression::arg($timestamp).')';
    }

    /**
     * Day of month from a timestamp.
     */
    public static function day(string|int|float $timestamp): string
    {
        return 'DAY('.Expression::arg($timestamp).')';
    }

    /**
     * Month from a timestamp.
     */
    public static function month(string|int|float $timestamp): string
    {
        return 'MONTH('.Expression::arg($timestamp).')';
    }

    /**
     * Quarter of the year from a timestamp.
     */
    public static function quarter(string|int|float $timestamp): string
    {
        return 'QUARTER('.Expression::arg($timestamp).')';
    }

    /**
     * Year from a timestamp.
     */
    public static function year(string|int|float $timestamp): string
    {
        return 'YEAR('.Expression::arg($timestamp).')';
    }

    /**
     * Weekday name for a timestamp.
     */
    public static function dayName(string|int|float $timestamp): string
    {
        return 'DAYNAME('.Expression::arg($timestamp).')';
    }

    /**
     * Month name for a timestamp.
     */
    public static function monthName(string|int|float $timestamp): string
    {
        return 'MONTHNAME('.Expression::arg($timestamp).')';
    }

    /**
     * Weekday index for a timestamp.
     */
    public static function dayOfWeek(string|int|float $timestamp): string
    {
        return 'DAYOFWEEK('.Expression::arg($timestamp).')';
    }

    /**
     * Day of the year for a timestamp.
     */
    public static function dayOfYear(string|int|float $timestamp): string
    {
        return 'DAYOFYEAR('.Expression::arg($timestamp).')';
    }

    /**
     * Year and week code for a timestamp.
     */
    public static function yearWeek(string|int|float $timestamp): string
    {
        return 'YEARWEEK('.Expression::arg($timestamp).')';
    }

    /**
     * Year and month code for a timestamp.
     */
    public static function yearMonth(string|int|float $timestamp): string
    {
        return 'YEARMONTH('.Expression::arg($timestamp).')';
    }

    /**
     * Year, month, and day code for a timestamp.
     */
    public static function yearMonthDay(string|int|float $timestamp): string
    {
        return 'YEARMONTHDAY('.Expression::arg($timestamp).')';
    }

    /**
     * Difference between two timestamps.
     */
    public static function timeDiff(string|int|float $left, string|int|float $right): string
    {
        return 'TIMEDIFF('.Expression::arg($left).', '.Expression::arg($right).')';
    }

    /**
     * Number of days between two timestamps.
     */
    public static function dateDiff(string|int|float $left, string|int|float $right): string
    {
        return 'DATEDIFF('.Expression::arg($left).', '.Expression::arg($right).')';
    }

    /**
     * Date part of a timestamp.
     */
    public static function date(string|int|float $timestamp): string
    {
        return 'DATE('.Expression::arg($timestamp).')';
    }

    /**
     * Time part of a timestamp.
     */
    public static function time(string|int|float $timestamp): string
    {
        return 'TIME('.Expression::arg($timestamp).')';
    }

    /**
     * Format a timestamp. The format string follows Manticore DATE_FORMAT().
     */
    public static function dateFormat(string|int|float $timestamp, string $format): string
    {
        return 'DATE_FORMAT('.Expression::arg($timestamp).', '.Expression::quote($format).')';
    }
}
