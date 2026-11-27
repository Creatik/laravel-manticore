<?php

declare(strict_types=1);

namespace Creatik\Manticore\Functions;

/**
 * Manticore mathematical expression helpers.
 *
 * @see https://manual.manticoresearch.com/Functions/Mathematical_functions
 */
final class Math
{
    /**
     * Absolute value of the argument.
     */
    public static function abs(string|int|float $x): string
    {
        return 'ABS('.self::arg($x).')';
    }

    /**
     * Arctangent of y/x in radians.
     */
    public static function atan2(string|int|float $y, string|int|float $x): string
    {
        return 'ATAN2('.self::arg($y).', '.self::arg($x).')';
    }

    /**
     * Sum of products of each bit of a mask and its weight.
     *
     * @param  string|int|float  ...$weights
     */
    public static function bitdot(string|int|float $mask, string|int|float ...$weights): string
    {
        $args = array_merge([$mask], $weights);

        return 'BITDOT('.implode(', ', array_map(self::arg(...), $args)).')';
    }

    /**
     * Smallest integer greater than or equal to the argument.
     */
    public static function ceil(string|int|float $x): string
    {
        return 'CEIL('.self::arg($x).')';
    }

    /**
     * Cosine of the argument.
     */
    public static function cos(string|int|float $x): string
    {
        return 'COS('.self::arg($x).')';
    }

    /**
     * CRC32 of a string argument.
     */
    public static function crc32(string|int|float $x): string
    {
        return 'CRC32('.self::arg($x).')';
    }

    /**
     * e raised to the power of the argument.
     */
    public static function exp(string|int|float $x): string
    {
        return 'EXP('.self::arg($x).')';
    }

    /**
     * N-th Fibonacci number. Values from 48 up wrap at 2^32.
     */
    public static function fibonacci(string|int|float $n): string
    {
        return 'FIBONACCI('.self::arg($n).')';
    }

    /**
     * Largest integer less than or equal to the argument.
     */
    public static function floor(string|int|float $x): string
    {
        return 'FLOOR('.self::arg($x).')';
    }

    /**
     * Greatest value in a JSON array or multi-value attribute.
     */
    public static function greatest(string $array): string
    {
        return 'GREATEST('.self::arg($array).')';
    }

    /**
     * Integer division of the first argument by the second.
     */
    public static function idiv(string|int|float $a, string|int|float $b): string
    {
        return 'IDIV('.self::arg($a).', '.self::arg($b).')';
    }

    /**
     * Least value in a JSON array or multi-value attribute.
     */
    public static function least(string $array): string
    {
        return 'LEAST('.self::arg($array).')';
    }

    /**
     * Natural logarithm of the argument.
     */
    public static function ln(string|int|float $x): string
    {
        return 'LN('.self::arg($x).')';
    }

    /**
     * Base-10 logarithm of the argument.
     */
    public static function log10(string|int|float $x): string
    {
        return 'LOG10('.self::arg($x).')';
    }

    /**
     * Base-2 logarithm of the argument.
     */
    public static function log2(string|int|float $x): string
    {
        return 'LOG2('.self::arg($x).')';
    }

    /**
     * Larger of the two arguments.
     */
    public static function max(string|int|float $a, string|int|float $b): string
    {
        return 'MAX('.self::arg($a).', '.self::arg($b).')';
    }

    /**
     * Smaller of the two arguments.
     */
    public static function min(string|int|float $a, string|int|float $b): string
    {
        return 'MIN('.self::arg($a).', '.self::arg($b).')';
    }

    /**
     * First argument raised to the power of the second.
     */
    public static function pow(string|int|float $base, string|int|float $exp): string
    {
        return 'POW('.self::arg($base).', '.self::arg($exp).')';
    }

    /**
     * Random float between 0 and 1. An optional seed resets the sequence per shard.
     */
    public static function rand(string|int|null $seed = null): string
    {
        return $seed === null ? 'RAND()' : 'RAND('.self::arg($seed).')';
    }

    /**
     * Sine of the argument.
     */
    public static function sin(string|int|float $x): string
    {
        return 'SIN('.self::arg($x).')';
    }

    /**
     * Square root of the argument.
     */
    public static function sqrt(string|int|float $x): string
    {
        return 'SQRT('.self::arg($x).')';
    }

    /**
     * Not implemented in Manticore. Equivalent: ATAN2(x, SQRT(1 - x*x)).
     */
    public static function asin(string|int|float $x): string
    {
        $arg = self::arg($x);

        return "ATAN2({$arg}, SQRT(1 - {$arg}*{$arg}))";
    }

    /**
     * Not implemented in Manticore. Equivalent: ATAN2(SQRT(1 - x*x), x).
     */
    public static function acos(string|int|float $x): string
    {
        $arg = self::arg($x);

        return "ATAN2(SQRT(1 - {$arg}*{$arg}), {$arg})";
    }

    /**
     * Not implemented in Manticore. Equivalent: ATAN2(x, 1).
     */
    public static function atan(string|int|float $x): string
    {
        return 'ATAN2('.self::arg($x).', 1)';
    }

    /**
     * Not implemented in Manticore. Equivalent: SIN(x) / COS(x).
     */
    public static function tan(string|int|float $x): string
    {
        $arg = self::arg($x);

        return "SIN({$arg}) / COS({$arg})";
    }

    /**
     * Not implemented in Manticore. Equivalent: d * PI/180.
     */
    public static function radians(string|int|float $degrees): string
    {
        return self::arg($degrees).' * 0.017453292519943295';
    }

    /**
     * Not implemented in Manticore. Equivalent: r * 180/PI.
     */
    public static function degrees(string|int|float $radians): string
    {
        return self::arg($radians).' * 57.29577951308232';
    }

    /**
     * Not implemented in Manticore. Constant pi.
     */
    public static function pi(): string
    {
        return '3.141592653589793';
    }

    private static function arg(string|int|float $value): string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (preg_match('/^[A-Za-z_][\w.]*(\([^)]*\))?$/', $value) === 1 || str_contains($value, '(')) {
            return $value;
        }

        return "'".str_replace("'", "\\'", $value)."'";
    }
}
