<?php

declare(strict_types=1);

namespace Creatik\Manticore\Search;

use Manticoresearch\Query;

/**
 * Raw JSON clause passed through to the official bool query.
 *
 * The client drops nulls while converting its own filters, so IS NULL needs this.
 */
final class Clause extends Query
{
    /**
     * @param  array<string, mixed>  $clause
     */
    public function __construct(private array $clause)
    {
    }

    /**
     * Return the clause unchanged, including nulls.
     *
     * @return array<string, mixed>
     */
    public function toArray()
    {
        return $this->clause;
    }
}
