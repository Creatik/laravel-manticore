<?php

declare(strict_types=1);

namespace Creatik\Manticore\Functions;

/**
 * Manticore type-casting expression helpers.
 *
 * @see https://manual.manticoresearch.com/Functions/Type_casting_functions
 */
final class Cast
{
    /**
     * Promote the argument to a 64-bit integer.
     */
    public static function bigint(string|int|float $value): string
    {
        return 'BIGINT('.Expression::arg($value).')';
    }

    /**
     * Promote the argument to a floating-point value.
     */
    public static function double(string|int|float $value): string
    {
        return 'DOUBLE('.Expression::arg($value).')';
    }

    /**
     * Promote the argument to a signed 64-bit integer.
     */
    public static function integer(string|int|float $value): string
    {
        return 'INTEGER('.Expression::arg($value).')';
    }

    /**
     * Convert the argument to a 32-bit unsigned integer.
     */
    public static function uint(string|int|float $value): string
    {
        return 'UINT('.Expression::arg($value).')';
    }

    /**
     * Convert the argument to a 64-bit unsigned integer.
     */
    public static function uint64(string|int|float $value): string
    {
        return 'UINT64('.Expression::arg($value).')';
    }

    /**
     * Reinterpret a 32-bit unsigned integer as a signed 64-bit integer.
     */
    public static function sint(string|int|float $value): string
    {
        return 'SINT('.Expression::arg($value).')';
    }
}
