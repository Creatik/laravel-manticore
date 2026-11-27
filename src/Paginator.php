<?php

declare(strict_types=1);

namespace Creatik\Manticore;

use Illuminate\Support\Collection;

/**
 * Page of search hits. Total comes from hits.total, not from the page size.
 */
final class Paginator
{
    /**
     * @param  Collection<int, mixed>  $items
     */
    public function __construct(
        private Collection $items,
        private int $total,
        private int $perPage,
        private int $currentPage,
    ) {
    }

    /**
     * Documents on this page.
     *
     * @return Collection<int, mixed>
     */
    public function items(): Collection
    {
        return $this->items;
    }

    /**
     * Total matches reported by Manticore.
     */
    public function total(): int
    {
        return $this->total;
    }

    /**
     * Page size.
     */
    public function perPage(): int
    {
        return $this->perPage;
    }

    /**
     * 1-based page number.
     */
    public function currentPage(): int
    {
        return $this->currentPage;
    }

    /**
     * Last page number, at least 1.
     */
    public function lastPage(): int
    {
        if ($this->perPage < 1) {
            return 1;
        }

        return max(1, (int) ceil($this->total / $this->perPage));
    }
}
