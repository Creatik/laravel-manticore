<?php

declare(strict_types=1);

namespace Creatik\Manticore\Functions;

/**
 * Manticore array and condition expression helpers.
 *
 * @see https://manual.manticoresearch.com/Functions/Arrays_and_conditions_functions
 */
final class Arrays
{
    /**
     * Return 1 when the condition is true for every element.
     *
     * Emits `ALL(price > 0 FOR price IN tags)`.
     */
    public static function all(string $variable, string $condition, string $array): string
    {
        return "ALL({$condition} FOR {$variable} IN {$array})";
    }

    /**
     * Return 1 when the condition is true for at least one element.
     */
    public static function any(string $variable, string $condition, string $array): string
    {
        return "ANY({$condition} FOR {$variable} IN {$array})";
    }

    /**
     * Return 1 when the point lies inside the polygon expression.
     */
    public static function contains(string $polygon, string|int|float $x, string|int|float $y): string
    {
        return 'CONTAINS('.$polygon.', '.Expression::arg($x).', '.Expression::arg($y).')';
    }

    /**
     * Return the second argument when the first is not zero, otherwise the third. This is IF().
     */
    public static function ifValue(string|int|float $condition, string|int|float $then, string|int|float $otherwise): string
    {
        return 'IF('.Expression::arg($condition).', '.Expression::arg($then).', '.Expression::arg($otherwise).')';
    }

    /**
     * Return 1 when the value equals any of the other arguments.
     *
     * @param  string|int|float  ...$options
     */
    public static function includes(string|int|float $value, string|int|float ...$options): string
    {
        $args = array_map(Expression::arg(...), array_merge([$value], $options));

        return 'IN('.implode(', ', $args).')';
    }

    /**
     * Index of the first element that matches the condition, or -1.
     */
    public static function indexOf(string $variable, string $condition, string $array): string
    {
        return "INDEXOF({$condition} FOR {$variable} IN {$array})";
    }

    /**
     * Index of the first cutoff that is greater than the value.
     *
     * @param  int|float  ...$points
     */
    public static function interval(string|int|float $value, int|float ...$points): string
    {
        $args = [Expression::arg($value)];
        foreach ($points as $point) {
            $args[] = Expression::number($point);
        }

        return 'INTERVAL('.implode(', ', $args).')';
    }

    /**
     * Number of elements in an MVA or JSON array.
     */
    public static function length(string $array): string
    {
        return 'LENGTH('.Expression::arg($array).')';
    }

    /**
     * Map an expression to replacement values. Each pair is `[condition, result]`.
     *
     * @param  array<int, array{0: string|int|float, 1: string|int|float}>  $pairs
     */
    public static function remap(string|int|float $expression, array $pairs): string
    {
        $args = [Expression::arg($expression)];
        foreach ($pairs as $pair) {
            $args[] = '('.Expression::arg($pair[0]).', '.Expression::arg($pair[1]).')';
        }

        return 'REMAP('.implode(', ', $args).')';
    }
}
