<?php

declare(strict_types=1);

namespace Creatik\Manticore\Functions;

/**
 * Remaining Manticore expression helpers.
 *
 * @see https://manual.manticoresearch.com/Functions/Other_functions
 */
final class Misc
{
    /**
     * Current connection id.
     */
    public static function connectionId(): string
    {
        return 'CONNECTION_ID()';
    }

    /**
     * Reciprocal-rank fusion score. Only valid when the query uses fusion_method=rrf.
     */
    public static function hybridScore(): string
    {
        return 'HYBRID_SCORE()';
    }

    /**
     * KNN vector distance. With several KNN clauses this is the minimum distance.
     */
    public static function knnDist(): string
    {
        return 'KNN_DIST()';
    }

    /**
     * Ids inserted or replaced by the last statement in this session.
     */
    public static function lastInsertId(): string
    {
        return 'LAST_INSERT_ID()';
    }

    /**
     * 63-bit identifier. Each call advances the auto-id counter.
     */
    public static function uuidShort(): string
    {
        return 'UUID_SHORT()';
    }
}
