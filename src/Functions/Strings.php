<?php

declare(strict_types=1);

namespace Creatik\Manticore\Functions;

/**
 * Manticore string expression helpers.
 *
 * @see https://manual.manticoresearch.com/Functions/String_functions
 */
final class Strings
{
    /**
     * Concatenate two or more strings. Non-string values must be passed through toString().
     *
     * @param  string|int|float  ...$parts
     */
    public static function concat(string|int|float ...$parts): string
    {
        return 'CONCAT('.implode(', ', array_map(Expression::arg(...), $parts)).')';
    }

    /**
     * Convert a numeric attribute or expression to a string.
     */
    public static function toString(string|int|float $value): string
    {
        return 'TO_STRING('.Expression::arg($value).')';
    }

    /**
     * Levenshtein edit distance between pattern and source.
     *
     * Set normalize to return a float in 0..1. length_delta skips the calculation
     * when the string lengths differ by more than that value.
     *
     * @param  array{normalize?: int|bool, length_delta?: int}  $options
     */
    public static function levenshtein(string|int|float $pattern, string|int|float $source, array $options = []): string
    {
        $call = 'LEVENSHTEIN('.Expression::arg($pattern).', '.Expression::arg($source);
        if ($options !== []) {
            $call .= ', '.Expression::map($options);
        }

        return $call.')';
    }

    /**
     * Return 1 when the RE2 pattern matches the attribute, otherwise 0.
     */
    public static function regex(string $attribute, string $pattern): string
    {
        return 'REGEX('.Expression::arg($attribute).', '.Expression::quote($pattern).')';
    }

    /**
     * Highlight a query inside text. Evaluated after LIMIT, so it runs only for returned rows.
     *
     * Extra arguments are option strings such as `limit=100`. Field-limited highlighting belongs in highlight().
     *
     * @param  string  ...$options
     */
    public static function snippet(string|int|float $text, string|int|float $query, string ...$options): string
    {
        $args = [Expression::arg($text), Expression::arg($query)];
        foreach ($options as $option) {
            $args[] = Expression::quote($option);
        }

        return 'SNIPPET('.implode(', ', $args).')';
    }

    /**
     * Substring around delimiter occurrences. A positive count keeps the left side, a negative count the right side.
     */
    public static function substringIndex(string|int|float $string, string $delimiter, int $count): string
    {
        return 'SUBSTRING_INDEX('.Expression::arg($string).', '.Expression::quote($delimiter).', '.$count.')';
    }

    /**
     * Convert the argument to upper case.
     */
    public static function upper(string|int|float $value): string
    {
        return 'UPPER('.Expression::arg($value).')';
    }

    /**
     * Convert the argument to lower case.
     */
    public static function lower(string|int|float $value): string
    {
        return 'LOWER('.Expression::arg($value).')';
    }
}
