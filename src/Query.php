<?php

declare(strict_types=1);

namespace Creatik\Manticore;

use Creatik\Manticore\Support\TableName;
use Illuminate\Support\Collection;
use Manticoresearch\Client;
use Manticoresearch\ResultHit;
use Manticoresearch\ResultSet;
use Manticoresearch\Search;
use Manticoresearch\Table;

/**
 * Laravel-style query builder over the official Manticore HTTP Search API.
 *
 * @see https://manual.manticoresearch.com/Searching/Full_text_matching/Basic_usage
 * @see https://manual.manticoresearch.com/Searching/Filters
 */
class Query
{
    protected Search $search;

    protected string $table;

    /** @var class-string<Model>|null */
    protected ?string $modelClass = null;

    protected ?ResultSet $lastResult = null;

    /**
     * @param  array{prefix?: string, force_prefix?: bool}  $options
     */
    public function __construct(
        protected Client $client,
        string $table,
        array $options = [],
    ) {
        $prefix = (string) ($options['prefix'] ?? '');
        $forcePrefix = (bool) ($options['force_prefix'] ?? false);
        $this->table = TableName::resolve($table, $prefix, $forcePrefix);
        $this->search = (new Search($this->client))->setTable($this->table);
    }

    /**
     * @param  class-string<Model>  $class
     */
    public function as(string $class): static
    {
        $this->modelClass = $class;

        return $this;
    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function engine(): Search
    {
        return $this->search;
    }

    /**
     * Full-text query using MATCH / query_string semantics.
     */
    public function match(string $query): static
    {
        $this->search->search($query);

        return $this;
    }

    /**
     * JSON "match" clause (field-scoped keywords).
     */
    public function matchIn(string $keywords, ?string $fields = null): static
    {
        $this->search->match($keywords, $fields);

        return $this;
    }

    public function matchPhrase(string $phrase, ?string $fields = null): static
    {
        $this->search->phrase($phrase, $fields);

        return $this;
    }

    /**
     * @param  mixed  $column
     * @param  mixed  $operator
     * @param  mixed  $value
     */
    public function where($column, $operator = null, $value = null): static
    {
        return $this->applyFilter($column, $operator, $value);
    }

    /**
     * Alias used by legacy CRM code.
     *
     * @param  mixed  $column
     * @param  mixed  $operator
     * @param  mixed  $value
     */
    public function andWhere($column, $operator = null, $value = null): static
    {
        return $this->where($column, $operator, $value);
    }

    /**
     * @param  mixed  $column
     * @param  mixed  $operator
     * @param  mixed  $value
     */
    public function orWhere($column, $operator = null, $value = null): static
    {
        return $this->applyFilter($column, $operator, $value, Search::FILTER_OR);
    }

    /**
     * @param  mixed  $column
     * @param  mixed  $operator
     * @param  mixed  $value
     */
    public function whereNot($column, $operator = null, $value = null): static
    {
        return $this->applyFilter($column, $operator, $value, Search::FILTER_NOT);
    }

    /**
     * @param  array<int, mixed>  $values
     */
    public function whereIn(string $column, array $values): static
    {
        $this->search->filter($column, 'in', $values);

        return $this;
    }

    /**
     * Alias used by legacy CRM code.
     *
     * @param  array<int, mixed>  $values
     */
    public function andWhereIn(string $column, array $values): static
    {
        return $this->whereIn($column, $values);
    }

    /**
     * @param  array{0: mixed, 1: mixed}  $values
     */
    public function whereBetween(string $column, array $values): static
    {
        $this->search->filter($column, 'range', $values);

        return $this;
    }

    /**
     * @param  string|array<int, string>  $columns
     */
    public function select($columns = ['*']): static
    {
        if ($columns === '*' || $columns === ['*']) {
            return $this;
        }

        if (! is_array($columns)) {
            $columns = preg_split('/\s*,\s*/', (string) $columns) ?: [];
        }
        $this->search->setSource(array_values($columns));

        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): static
    {
        $this->search->sort($column, strtolower($direction) === 'desc' ? 'desc' : 'asc');

        return $this;
    }

    public function orderByDesc(string $column): static
    {
        return $this->orderBy($column, 'desc');
    }

    public function limit(int $limit, ?int $offset = null): static
    {
        $this->search->limit($limit);
        if ($offset !== null) {
            $this->search->offset($offset);
        }

        return $this;
    }

    public function offset(int $offset): static
    {
        $this->search->offset($offset);

        return $this;
    }

    public function maxMatches(int $maxMatches): static
    {
        $this->search->maxMatches($maxMatches);

        return $this;
    }

    public function option(string $name, mixed $value): static
    {
        $this->search->option($name, $value);

        return $this;
    }

    /**
     * @param  array<int|string, mixed>  $fields
     * @param  array<string, mixed>  $settings
     */
    public function highlight(array $fields = [], array $settings = []): static
    {
        $this->search->highlight($fields, $settings);

        return $this;
    }

    public function facet(
        string $field,
        ?string $group = null,
        ?int $limit = null,
        ?string $sortField = null,
        string $sortDirection = 'desc',
    ): static {
        $this->search->facet($field, $group, $limit, $sortField, $sortDirection);

        return $this;
    }

    /**
     * Compiled HTTP search body (no network). Useful for tests/debugging.
     *
     * @return array<string, mixed>
     */
    public function toSearchBody(): array
    {
        return $this->search->compile();
    }

    /**
     * @return Collection<int, object>
     */
    public function get($columns = null): Collection
    {
        if ($columns !== null) {
            $this->select($columns);
        }

        $this->lastResult = $this->search->get();

        $items = [];
        foreach ($this->lastResult as $hit) {
            if (! $hit instanceof ResultHit) {
                continue;
            }
            $items[] = $this->hydrateHit($hit);
        }

        return collect($items);
    }

    public function first($columns = null): mixed
    {
        $this->limit(1);
        $items = $this->get($columns);

        return $items->first();
    }

    public function find(int|string $id): mixed
    {
        return $this->where($this->modelClass
            ? (new $this->modelClass)->getKeyName()
            : 'id', $id)->first();
    }

    public function value(string $column): mixed
    {
        $row = $this->first([$column]);
        if ($row === null) {
            return null;
        }

        return is_array($row) ? ($row[$column] ?? null) : data_get($row, $column);
    }

    /**
     * @return Collection<int, mixed>
     */
    public function pluck(string $column): Collection
    {
        return $this->get()->pluck($column);
    }

    public function count(): int
    {
        $this->get();

        return (int) ($this->lastResult?->getTotal() ?? 0);
    }

    /**
     * Run the search and return the official ResultSet (low-level / migration).
     */
    public function exec(): ResultSet
    {
        $this->lastResult = $this->search->get();

        return $this->lastResult;
    }

    public function lastResult(): ?ResultSet
    {
        return $this->lastResult;
    }

    /**
     * Escape a MATCH value via the official client helper.
     */
    public static function escapeMatch(string $value): string
    {
        return Table::escape($value);
    }

    /**
     * Proxy remaining calls to the underlying Search object.
     *
     * @param  array<int, mixed>  $parameters
     */
    public function __call(string $method, array $parameters): mixed
    {
        $result = $this->search->{$method}(...$parameters);

        if ($result instanceof Search) {
            return $this;
        }

        return $result;
    }

    /**
     * @param  mixed  $column
     * @param  mixed  $operator
     * @param  mixed  $value
     */
    protected function applyFilter($column, $operator = null, $value = null, string $boolean = Search::FILTER_AND): static
    {
        // Raw filter string from legacy code: where('show_in_catalog = 1')
        if (is_string($column) && $operator === null && $value === null && $this->looksLikeRawExpression($column)) {
            [$attr, $op, $val] = $this->parseRawExpression($column);
            $this->search->filter($attr, $op, $val, $boolean);

            return $this;
        }

        // Two-argument form: where('col', $value)
        if ($value === null && ! $this->isOperator($operator)) {
            $value = $operator;
            $operator = '=';
        }

        $this->search->filter($column, (string) $operator, $value, $boolean);

        return $this;
    }

    protected function looksLikeRawExpression(string $column): bool
    {
        return (bool) preg_match('/[=<>]|^\s*\w+\s+(is|in|between)\b/i', $column);
    }

    /**
     * @return array{0: string, 1: string, 2: mixed}
     */
    protected function parseRawExpression(string $expression): array
    {
        if (preg_match('/^\s*([`\w]+)\s*(=|!=|<>|>=|<=|>|<)\s*(.+?)\s*$/', $expression, $m)) {
            $val = trim($m[3]);
            if (is_numeric($val)) {
                $val = str_contains($val, '.') ? (float) $val : (int) $val;
            } else {
                $val = trim($val, " \t\n\r\0\x0B'\"");
            }

            $op = $m[2] === '!=' ? '<>' : $m[2];

            return [$m[1], $op, $val];
        }

        // Fallback: treat whole expression as equals on a dummy — prefer equals 1 for "flag = 1" already handled.
        return [$expression, '=', 1];
    }

    protected function isOperator(mixed $operator): bool
    {
        if (! is_string($operator)) {
            return false;
        }

        return in_array(strtolower($operator), [
            '=', '!=', '<>', '>', '>=', '<', '<=', 'in', 'range', 'equals', 'lt', 'lte', 'gt', 'gte',
        ], true);
    }

    protected function hydrateHit(ResultHit $hit): object
    {
        if ($this->modelClass !== null) {
            return $this->modelClass::newFromHit($hit);
        }

        $data = $hit->getData();
        if (! is_array($data)) {
            $data = [];
        }

        $data['id'] = $hit->getId();
        $data['_score'] = $hit->getScore();

        return (object) $data;
    }
}
