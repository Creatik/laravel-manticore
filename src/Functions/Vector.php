<?php

declare(strict_types=1);

namespace Creatik\Manticore\Functions;

/**
 * Column definition for a KNN float vector.
 *
 * The string is the type clause of CREATE TABLE / ALTER TABLE ADD COLUMN.
 *
 * @see https://manual.manticoresearch.com/Searching/KNN
 */
final class Vector
{
    /**
     * One vector per document (`float_vector`).
     *
     * `dims` is required for vectors you insert yourself. Omit it when `model`
     * generates embeddings. `similarity` is `l2`, `ip`, or `cosine`.
     *
     * @param  array{
     *     dims?: int,
     *     similarity?: string,
     *     type?: string,
     *     m?: int,
     *     ef_construction?: int,
     *     quantization?: string,
     *     model?: string,
     *     from?: string,
     *     api_key?: string,
     *     api_url?: string,
     *     api_timeout?: int,
     *     max_input_tokens?: int,
     *     chunk_strategy?: string,
     *     max_tokens?: int,
     *     overlap_tokens?: int,
     *     max_chunks?: int
     * }  $options
     */
    public static function column(array $options = []): string
    {
        return self::definition('float_vector', $options);
    }

    /**
     * Several vectors per document (`float_vector_array`).
     *
     * Use this with chunk strategies `fixed`, `recursive`, and `sentence`.
     * A document matches when any of its vectors is near the query.
     *
     * @param  array{
     *     dims?: int,
     *     similarity?: string,
     *     type?: string,
     *     m?: int,
     *     ef_construction?: int,
     *     quantization?: string,
     *     model?: string,
     *     from?: string,
     *     api_key?: string,
     *     api_url?: string,
     *     api_timeout?: int,
     *     max_input_tokens?: int,
     *     chunk_strategy?: string,
     *     max_tokens?: int,
     *     overlap_tokens?: int,
     *     max_chunks?: int
     * }  $options
     */
    public static function arrayColumn(array $options = []): string
    {
        return self::definition('float_vector_array', $options);
    }

    /**
     * @param  array<string, int|string>  $options
     */
    private static function definition(string $type, array $options): string
    {
        $parts = [$type, "knn_type='".self::literal((string) ($options['type'] ?? 'hnsw'))."'"];

        $map = [
            'dims' => 'knn_dims',
            'similarity' => 'hnsw_similarity',
            'm' => 'hnsw_m',
            'ef_construction' => 'hnsw_ef_construction',
            'quantization' => 'quantization',
            'model' => 'model_name',
            'from' => 'from',
            'api_key' => 'api_key',
            'api_url' => 'api_url',
            'api_timeout' => 'api_timeout',
            'max_input_tokens' => 'max_input_tokens',
            'chunk_strategy' => 'chunk_strategy',
            'max_tokens' => 'max_tokens',
            'overlap_tokens' => 'overlap_tokens',
            'max_chunks' => 'max_chunks',
        ];

        foreach ($map as $key => $sql) {
            if (! array_key_exists($key, $options)) {
                continue;
            }
            $parts[] = $sql."='".self::literal((string) $options[$key])."'";
        }

        return implode(' ', $parts);
    }

    /**
     * Keep a column option inside single quotes.
     */
    private static function literal(string $value): string
    {
        return str_replace("'", "\\'", $value);
    }
}
