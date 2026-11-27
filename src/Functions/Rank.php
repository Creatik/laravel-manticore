<?php

declare(strict_types=1);

namespace Creatik\Manticore\Functions;

/**
 * Manticore searching and ranking expression helpers.
 *
 * @see https://manual.manticoresearch.com/Functions/Searching_and_ranking_functions
 */
final class Rank
{
    /**
     * BM25A score. Requires the expr ranker and index_field_lengths.
     */
    public static function bm25a(float $k1, float $b, ?float $avgdl = null): string
    {
        $args = self::float($k1).', '.self::float($b);
        if ($avgdl !== null) {
            $args .= ', '.self::float($avgdl);
        }

        return "BM25A({$args})";
    }

    /**
     * BM25F score with per-field weights. Requires the expr ranker and index_field_lengths.
     *
     * @param  array<string, int|float>  $fieldWeights
     */
    public static function bm25f(float $k1, float $b, array $fieldWeights): string
    {
        $fields = [];
        foreach ($fieldWeights as $field => $weight) {
            $fields[] = $field.'='.(is_float($weight) ? self::float($weight) : (string) $weight);
        }

        return 'BM25F('.self::float($k1).', '.self::float($b).', {'.implode(', ', $fields).'})';
    }

    /**
     * Attribute value, or the default when that attribute is missing.
     */
    public static function exist(string $attribute, int|float|string $default): string
    {
        $value = is_string($default) ? "'".str_replace("'", "\\'", $default)."'" : (string) $default;

        return "EXIST('".str_replace("'", "\\'", $attribute)."', {$value})";
    }

    /**
     * Sort key of the worst hit in the current top-N window.
     */
    public static function minTopSortval(): string
    {
        return 'MIN_TOP_SORTVAL()';
    }

    /**
     * Weight of the worst hit in the current top-N window.
     */
    public static function minTopWeight(): string
    {
        return 'MIN_TOP_WEIGHT()';
    }

    /**
     * Ranking factors for the match. Requires the expr ranker and a non-fullscan query.
     *
     * @param  array{json?: int|bool, no_atc?: int|bool}  $options
     */
    public static function packedfactors(array $options = []): string
    {
        if ($options === []) {
            return 'PACKEDFACTORS()';
        }

        $parts = [];
        foreach ($options as $key => $value) {
            $parts[] = $key.'='.(is_bool($value) ? (int) $value : (string) $value);
        }

        return 'PACKEDFACTORS({'.implode(', ', $parts).'})';
    }

    /**
     * Drop adjacent rows that repeat the same column value.
     */
    public static function removeRepeats(string $resultSet, string $column, int $offset, int $limit): string
    {
        return "REMOVE_REPEATS({$resultSet}, {$column}, {$offset}, {$limit})";
    }

    /**
     * Calculated matching score. Results are ordered by it when no sort is set.
     */
    public static function weight(): string
    {
        return 'WEIGHT()';
    }

    /**
     * Matched zone spans as id:order pairs.
     */
    public static function zonespanlist(): string
    {
        return 'ZONESPANLIST()';
    }

    /**
     * Current full-text query string. Intended for use with SNIPPET().
     */
    public static function query(): string
    {
        return 'QUERY()';
    }

    /**
     * Comma-separated values of an attribute across the current group.
     */
    public static function groupConcat(string $attribute): string
    {
        return 'GROUP_CONCAT('.Expression::arg($attribute).')';
    }

    /**
     * Highlighted snippet stored with the hit. Options match HIGHLIGHT().
     *
     * @param  array<string, string|int|float|bool>  $options
     */
    public static function highlight(array $options = []): string
    {
        if ($options === []) {
            return 'HIGHLIGHT()';
        }

        return 'HIGHLIGHT('.Expression::map($options).')';
    }

    private static function float(float $value): string
    {
        $formatted = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');

        return str_contains($formatted, '.') ? $formatted : $formatted.'.0';
    }
}
