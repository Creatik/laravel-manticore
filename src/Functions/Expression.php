<?php

declare(strict_types=1);

namespace Creatik\Manticore\Functions;

/**
 * Shared formatting for Manticore SQL expressions.
 */
final class Expression
{
    /**
     * Format a number, identifier, or string literal for an expression argument.
     */
    public static function arg(string|int|float $value): string
    {
        if (is_int($value) || is_float($value)) {
            return self::number($value);
        }

        if (preg_match('/^[A-Za-z_][\w.]*(\([^)]*\))?$/', $value) === 1 || str_contains($value, '(')) {
            return $value;
        }

        return self::quote($value);
    }

    /**
     * Quote a string literal.
     */
    public static function quote(string $value): string
    {
        return "'".str_replace("'", "\\'", $value)."'";
    }

    /**
     * Format a number without scientific notation.
     */
    public static function number(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        $formatted = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }

    /**
     * Format `{key=value, ...}` option maps. Values stay unquoted identifiers.
     *
     * @param  array<string, string|int|float|bool>  $options
     */
    public static function map(array $options): string
    {
        $parts = [];
        foreach ($options as $key => $value) {
            if (is_bool($value)) {
                $value = (int) $value;
            } elseif (is_float($value)) {
                $value = self::number($value);
            }

            $parts[] = $key.'='.$value;
        }

        return '{'.implode(', ', $parts).'}';
    }
}
