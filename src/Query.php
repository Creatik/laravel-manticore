<?php

declare(strict_types=1);

namespace Creatik\Manticore;

use Creatik\Manticore\Functions\Geo;
use Creatik\Manticore\Search\Clause;
use Creatik\Manticore\Sql\Statement;
use Creatik\Manticore\Support\TableName;
use Illuminate\Support\Collection;
use Manticoresearch\Client;
use Manticoresearch\Query\JoinQuery;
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
     * KNN clauses collected for POST /search. One object, or an array when several are set.
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $knnClauses = [];

    /**
     * The single numeric KNN target was passed through the official client, so filters stay nested.
     */
    protected bool $knnViaClient = false;

    /**
     * Move a KNN filter out to the top-level query. Required for hybrid fusion.
     */
    protected bool $liftKnnFilter = false;

    /**
     * Shorthand hybrid search body. Mutually exclusive with knn.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $hybrid = null;

    /**
     * Build a search against a table. A leading "?" in the name is replaced with the connection prefix.
     *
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
     * Hydrate result rows into the given model class.
     *
     * @param  class-string<Model>  $class
     */
    public function as(string $class): static
    {
        $this->modelClass = $class;

        return $this;
    }

    /**
     * Resolved table name sent to Manticore.
     */
    public function getTable(): string
    {
        return $this->table;
    }

    /**
     * Underlying official Search object.
     */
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

    /**
     * Phrase match (`match_phrase`).
     */
    public function matchPhrase(string $phrase, ?string $fields = null): static
    {
        $this->search->phrase($phrase, $fields);

        return $this;
    }

    /**
     * Attribute filter combined with the full-text query as AND.
     *
     * Accepts `where($column, $value)`, `where($column, $operator, $value)`,
     * or a raw expression such as `where('show_in_catalog = 1')`.
     *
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
     * Attribute filter combined with OR (`should`).
     *
     * @param  mixed  $column
     * @param  mixed  $operator
     * @param  mixed  $value
     */
    public function orWhere($column, $operator = null, $value = null): static
    {
        return $this->applyFilter($column, $operator, $value, Search::FILTER_OR);
    }

    /**
     * Attribute filter that must not match (`must_not`).
     *
     * @param  mixed  $column
     * @param  mixed  $operator
     * @param  mixed  $value
     */
    public function whereNot($column, $operator = null, $value = null): static
    {
        return $this->applyFilter($column, $operator, $value, Search::FILTER_NOT);
    }

    /**
     * Filter documents whose attribute is one of the given values.
     *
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
     * Inclusive range filter on a numeric attribute.
     *
     * @param  array{0: mixed, 1: mixed}  $values
     */
    public function whereBetween(string $column, array $values): static
    {
        $this->search->filter($column, 'range', $values);

        return $this;
    }

    /**
     * Match documents whose attribute is null.
     */
    public function whereNull(string $column): static
    {
        $this->search->filter(new Clause(['equals' => [$column => null]]));

        return $this;
    }

    /**
     * Match documents whose attribute is not null.
     */
    public function whereNotNull(string $column): static
    {
        $this->search->notFilter(new Clause(['equals' => [$column => null]]));

        return $this;
    }

    /**
     * Exclude documents whose attribute is one of the given values.
     *
     * @param  array<int, mixed>  $values
     */
    public function whereNotIn(string $column, array $values): static
    {
        $this->search->notFilter($column, 'in', $values);

        return $this;
    }

    /**
     * Exclude documents whose attribute falls inside the inclusive range.
     *
     * @param  array{0: mixed, 1: mixed}  $values
     */
    public function whereNotBetween(string $column, array $values): static
    {
        $this->search->notFilter($column, 'range', $values);

        return $this;
    }

    /**
     * KNN search on a float vector column.
     *
     * The target is a query vector, a document id, or text. Text is embedded only when
     * the column has auto-embeddings. Pass options as the third argument, or as the
     * fourth when `k` is set: `ef`, `rescore`, `oversampling`, `early_termination`, `prefilter`, `name`.
     * A second call adds another KNN clause for hybrid fusion.
     *
     * @param  array<int, int|float>|int|string  $target
     * @param  array<string, mixed>|int|null  $documents
     * @param  array<string, mixed>  $options
     * @see https://manual.manticoresearch.com/Searching/KNN
     */
    public function knn(string $field, array|int|string $target, array|int|null $documents = null, array $options = []): static
    {
        if (is_array($documents)) {
            $options = $documents;
            $documents = null;
        }

        $clause = ['field' => $field];
        if (is_int($target)) {
            $clause['doc_id'] = $target;
        } elseif (is_string($target)) {
            $clause['query'] = $target;
        } else {
            $clause['query'] = array_values($target);
        }
        if ($documents !== null) {
            $clause['k'] = $documents;
        }
        if (isset($options['name'])) {
            $clause['name'] = $options['name'];
            unset($options['name']);
        }
        foreach (['ef', 'rescore', 'oversampling', 'early_termination', 'prefilter'] as $key) {
            if (array_key_exists($key, $options)) {
                $clause[$key] = $options[$key];
            }
        }

        $this->knnClauses[] = $clause;
        if (count($this->knnClauses) === 1 && ! is_string($target)) {
            $this->search->knn($field, $target, $documents ?? 1);
            $this->knnViaClient = true;
            if ($documents === null) {
                $this->knnClauses[0]['k'] = null;
            }
        }

        return $this;
    }

    /**
     * Fuse full-text and KNN hits with reciprocal rank fusion.
     *
     * Attribute filters stay on both sub-queries. Without this call, KNN plus MATCH
     * is a vector search filtered by the text, not a hybrid search.
     *
     * @param  array{rank_constant?: int, window_size?: int, weights?: array<string, int|float>}  $options
     * @see https://manual.manticoresearch.com/Searching/Hybrid_search
     */
    public function fusion(array $options = []): static
    {
        $this->liftKnnFilter = true;
        $this->option('fusion_method', 'rrf');
        if (isset($options['rank_constant'])) {
            $this->option('rank_constant', $options['rank_constant']);
        }
        if (isset($options['window_size'])) {
            $this->option('window_size', $options['window_size']);
        }
        if (isset($options['weights'])) {
            $this->option('fusion_weights', $options['weights']);
        }

        return $this;
    }

    /**
     * Hybrid search from one text string on a table with auto-embeddings.
     *
     * The `hybrid` object cannot be combined with `knn`.
     *
     * @see https://manual.manticoresearch.com/Searching/Hybrid_search
     */
    public function hybrid(string $query, ?string $field = null): static
    {
        $this->hybrid = ['query' => $query];
        if ($field !== null) {
            $this->hybrid['field'] = $field;
        }

        return $this;
    }

    /**
     * Keep documents inside a geodistance. The distance is an expression alias.
     *
     * GEODIST() cannot be written directly in a filter, so the alias is selected
     * and then compared. Coordinates are radians unless `in` is `deg`.
     *
     * @param  array{in?: string, out?: string, method?: string}  $options
     */
    public function whereDistance(
        string $alias,
        string $latitude,
        string $longitude,
        float $pointLatitude,
        float $pointLongitude,
        float $max,
        array $options = [],
    ): static {
        $this->expression($alias, Geo::distance(
            $latitude,
            $longitude,
            $pointLatitude,
            $pointLongitude,
            $options,
        ));

        return $this->where($alias, '<=', $max);
    }

    /**
     * Join another table on equal fields. Type is `inner` or `left`.
     */
    public function join(
        string $table,
        string $leftField,
        string $rightField,
        string $type = 'left',
        string $leftFieldType = 'int',
    ): static {
        $this->search->join(new JoinQuery($type, $table, $leftField, $rightField, $leftFieldType));

        return $this;
    }

    /**
     * Group hits by an attribute. This is a terms aggregation, same as facet().
     */
    public function groupBy(string $field, ?int $size = null): static
    {
        return $this->facet($field, $field, $size);
    }

    /**
     * Enable scroll pagination, or continue it with a token from the previous response.
     */
    public function scroll(bool|string $token = true): static
    {
        $this->search->option('scroll', $token);

        return $this;
    }

    /**
     * Set limit and offset for a 1-based page without running the search.
     */
    public function forPage(int $page, int $perPage = 20): static
    {
        $page = max(1, $page);

        return $this->limit($perPage, ($page - 1) * $perPage);
    }

    /**
     * Run the search and return one page. Total is hits.total.
     */
    public function paginate(int $perPage = 20, int $page = 1): Paginator
    {
        $this->forPage($page, $perPage);
        $items = $this->get();

        return new Paginator(
            $items,
            (int) ($this->lastResult()?->getTotal() ?? 0),
            $perPage,
            max(1, $page),
        );
    }

    /**
     * Restrict stored fields returned in `_source`. `*` keeps the server default.
     *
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

    /**
     * Sort by an attribute or expression. Direction is `asc` or `desc`.
     */
    public function orderBy(string $column, string $direction = 'asc'): static
    {
        $this->search->sort($column, strtolower($direction) === 'desc' ? 'desc' : 'asc');

        return $this;
    }

    /**
     * Sort by an attribute or expression in descending order.
     */
    public function orderByDesc(string $column): static
    {
        return $this->orderBy($column, 'desc');
    }

    /**
     * Limit the hit window. An optional second argument sets the offset.
     */
    public function limit(int $limit, ?int $offset = null): static
    {
        $this->search->limit($limit);
        if ($offset !== null) {
            $this->search->offset($offset);
        }

        return $this;
    }

    /**
     * Skip this many hits before returning results.
     */
    public function offset(int $offset): static
    {
        $this->search->offset($offset);

        return $this;
    }

    /**
     * Raise the result-set window (default 1000). Pagination past this value fails.
     */
    public function maxMatches(int $maxMatches): static
    {
        $this->search->maxMatches($maxMatches);

        return $this;
    }

    /**
     * Set a query option such as `ranker` or `max_matches`.
     *
     * @see https://manual.manticoresearch.com/Searching/Options
     */
    public function option(string $name, mixed $value): static
    {
        $this->search->option($name, $value);

        return $this;
    }

    /**
     * Per-field full-text weights. Maps to option field_weights.
     *
     * @param  array<string, int>  $weights
     */
    public function fieldWeights(array $weights): static
    {
        return $this->option('field_weights', $weights);
    }

    /**
     * Fuzzy matching for the full-text query. Distance is the allowed Levenshtein edits.
     *
     * @see https://manual.manticoresearch.com/Searching/Spell_correction
     */
    public function fuzzy(bool|int $enabled = true, ?int $distance = null): static
    {
        $this->option('fuzzy', (int) (bool) $enabled);
        if ($distance !== null) {
            $this->option('distance', $distance);
        }

        return $this;
    }

    /**
     * Expression ranker required by BM25A/BM25F/PACKEDFACTORS.
     */
    public function ranker(string $expression): static
    {
        if (! str_starts_with(strtolower($expression), 'expr(')) {
            $expression = "expr('".str_replace("'", "\\'", $expression)."')";
        }

        return $this->option('ranker', $expression);
    }

    /**
     * Request highlighted snippets for matched text fields.
     *
     * @param  array<int|string, mixed>  $fields
     * @param  array<string, mixed>  $settings
     */
    public function highlight(array $fields = [], array $settings = []): static
    {
        $this->search->highlight($fields, $settings);

        return $this;
    }

    /**
     * Computed field via script_fields (SQL expressions, including math functions).
     *
     * @see https://manual.manticoresearch.com/Functions/Mathematical_functions
     * @see https://manual.manticoresearch.com/Searching/Expressions
     */
    public function expression(string $name, string $expression): static
    {
        $this->search->expression($name, $expression);

        return $this;
    }

    /**
     * Add a terms aggregation (faceted search) on an attribute.
     */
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
     * Maps to POST /search. @see https://raw.githubusercontent.com/manticoresoftware/openapi/master/manticore.yml
     *
     * @return array<string, mixed>
     */
    public function toSearchBody(): array
    {
        $body = $this->search->compile();

        if ($this->hybrid !== null) {
            unset($body['knn']);
            $body['hybrid'] = $this->hybrid;

            return $body;
        }

        if ($this->knnClauses === []) {
            return $body;
        }

        if (count($this->knnClauses) === 1 && $this->knnViaClient) {
            foreach ($this->knnClauses[0] as $key => $value) {
                if (in_array($key, ['field', 'query', 'doc_id', 'k'], true)) {
                    continue;
                }
                $body['knn'][$key] = $value;
            }
            if (($this->knnClauses[0]['k'] ?? false) === null) {
                unset($body['knn']['k']);
            }
            if ($this->liftKnnFilter) {
                $this->liftKnnFilter($body);
            }

            return $body;
        }

        if (isset($body['knn']['filter']) && ! isset($body['query'])) {
            $body['query'] = $body['knn']['filter'];
        }
        unset($body['knn']);
        $body['knn'] = count($this->knnClauses) === 1 ? $this->knnClauses[0] : $this->knnClauses;

        return $body;
    }

    /**
     * Move filters nested in knn.filter up to the top-level query.
     *
     * Hybrid fusion reads the text query from `query`, not from the KNN filter.
     *
     * @param  array<string, mixed>  $body
     */
    protected function liftKnnFilter(array &$body): void
    {
        if (! isset($body['knn']['filter']) || isset($body['query'])) {
            return;
        }

        $body['query'] = $body['knn']['filter'];
        unset($body['knn']['filter']);
    }

    /**
     * Build the JSON body for POST /insert without sending it.
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    public function insertBody(array $doc, int $id = 0): array
    {
        return [
            'table' => $this->table,
            'id' => $id,
            'doc' => $doc,
        ];
    }

    /**
     * Build the JSON body for POST /replace without sending it.
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    public function replaceBody(array $doc, int $id): array
    {
        return [
            'table' => $this->table,
            'id' => $id,
            'doc' => $doc,
        ];
    }

    /**
     * Build the JSON body for POST /update without sending it.
     *
     * Uses the document id when given, otherwise the current search query.
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    public function updateBody(array $doc, ?int $id = null): array
    {
        $body = [
            'table' => $this->table,
            'doc' => $doc,
        ];

        if ($id !== null) {
            $body['id'] = $id;
        } else {
            $search = $this->toSearchBody();
            $body['query'] = $search['query'] ?? ['match_all' => new \stdClass()];
        }

        return $body;
    }

    /**
     * Build the JSON body for POST /delete without sending it.
     *
     * Uses the document id when given, otherwise the current search query.
     *
     * @return array<string, mixed>
     */
    public function deleteBody(?int $id = null): array
    {
        $body = ['table' => $this->table];

        if ($id !== null) {
            $body['id'] = $id;
        } else {
            $search = $this->toSearchBody();
            $body['query'] = $search['query'] ?? ['match_all' => new \stdClass()];
        }

        return $body;
    }

    /**
     * Build the JSON body for POST /autocomplete without sending it.
     *
     * @return array<string, mixed>
     */
    public function autocompleteBody(string $query): array
    {
        return [
            'table' => $this->table,
            'query' => $query,
        ];
    }

    /**
     * Insert one document. Pass id 0 to let Manticore assign an id.
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    public function insert(array $doc, int $id = 0): array
    {
        return $this->client->table($this->table)->addDocument($doc, $id);
    }

    /**
     * Send a mixed bulk batch of insert, replace, update, and delete operations.
     *
     * Each item is one action: `['insert' => ['id' => 1, 'doc' => [...]]]`.
     * The table name is added when an operation omits it.
     *
     * @param  array<int, array<string, array<string, mixed>>>  $operations
     * @return array<string, mixed>
     */
    public function bulk(array $operations): array
    {
        $result = $this->client->bulk(['body' => $this->bulkBody($operations)]);

        return is_array($result) ? $result : [];
    }

    /**
     * NDJSON bulk operations with the table name filled in, without sending them.
     *
     * @param  array<int, array<string, array<string, mixed>>>  $operations
     * @return array<int, array<string, array<string, mixed>>>
     */
    public function bulkBody(array $operations): array
    {
        $body = [];
        foreach ($operations as $operation) {
            $action = (string) array_key_first($operation);
            $payload = $operation[$action];
            $payload['table'] ??= $this->table;
            $body[] = [$action => $payload];
        }

        return $body;
    }

    /**
     * Partially replace a document via POST /{table}/_update/{id}.
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    public function updatePartial(int $id, array $doc): array
    {
        $result = $this->client->partialReplace($this->table, $id, [
            'body' => $this->updatePartialBody($doc),
        ]);

        return is_array($result) ? $result : [];
    }

    /**
     * Body for a partial document replace, without sending it.
     *
     * @param  array<string, mixed>  $doc
     * @return array{doc: array<string, mixed>}
     */
    public function updatePartialBody(array $doc): array
    {
        return ['doc' => $doc];
    }

    /**
     * Run a percolate search: stored queries matched against one document.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    public function percolate(array $document): array
    {
        $result = $this->client->pq()->search([
            'table' => $this->table,
            'body' => $this->percolateBody($document),
        ]);

        return is_array($result) ? $result : [];
    }

    /**
     * Body for POST /pq/{table}/search, without sending it.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    public function percolateBody(array $document): array
    {
        return [
            'query' => [
                'percolate' => [
                    'document' => $document,
                ],
            ],
        ];
    }

    /**
     * Insert many documents in one bulk request.
     *
     * @param  array<int, array<string, mixed>>  $documents
     * @return array<string, mixed>
     */
    public function insertMany(array $documents): array
    {
        return $this->client->table($this->table)->addDocuments($documents);
    }

    /**
     * Replace a document by id (insert if it does not exist).
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    public function replace(array $doc, int $id): array
    {
        return $this->client->table($this->table)->replaceDocument($doc, $id);
    }

    /**
     * Update one document by id, or every document matching the current query.
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    public function update(array $doc, ?int $id = null): array
    {
        $table = $this->client->table($this->table);

        if ($id !== null) {
            return $table->updateDocument($doc, $id);
        }

        return $table->updateDocuments($doc, $this->updateBody($doc)['query']);
    }

    /**
     * Delete one document by id, or every document matching the current query.
     *
     * @return array<string, mixed>
     */
    public function delete(?int $id = null): array
    {
        $table = $this->client->table($this->table);

        if ($id !== null) {
            return $table->deleteDocument($id);
        }

        return $table->deleteDocuments($this->deleteBody()['query']);
    }

    /**
     * Store a percolate rule. Pass an id to replace `/pq/{table}/doc/{id}`.
     *
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>
     */
    public function percolateRule(array $rule, ?int $id = null): array
    {
        $params = [
            'table' => $this->table,
            'body' => $rule,
        ];
        if ($id !== null) {
            $params['id'] = $id;
        }

        $result = $this->client->pq()->doc($params);

        return is_array($result) ? $result : [];
    }

    /**
     * CREATE TABLE for this query's table, then send it.
     *
     * @param  array<string, string|array{type: string, options?: array<int, string>}>  $columns
     * @param  array<string, string|int|float|bool>  $settings
     * @return array<int, mixed>
     */
    public function createTable(array $columns, array $settings = [], bool $ifNotExists = false): array
    {
        return $this->runSql($this->createTableSql($columns, $settings, $ifNotExists));
    }

    /**
     * SQL for CREATE TABLE, without sending it.
     *
     * @param  array<string, string|array{type: string, options?: array<int, string>}>  $columns
     * @param  array<string, string|int|float|bool>  $settings
     */
    public function createTableSql(array $columns, array $settings = [], bool $ifNotExists = false): string
    {
        return Statement::createTable($this->table, $columns, $settings, $ifNotExists);
    }

    /**
     * CREATE TABLE LIKE, optionally copying documents.
     *
     * @return array<int, mixed>
     */
    public function createTableLike(string $source, bool $withData = false): array
    {
        return $this->runSql($this->createTableLikeSql($source, $withData));
    }

    /**
     * SQL for CREATE TABLE LIKE, without sending it.
     */
    public function createTableLikeSql(string $source, bool $withData = false): string
    {
        return Statement::createTableLike($this->table, $source, $withData);
    }

    /**
     * DESCRIBE this table.
     *
     * @return array<int, mixed>
     */
    public function describe(): array
    {
        return $this->runSql($this->describeSql());
    }

    /**
     * SQL for DESCRIBE, without sending it.
     */
    public function describeSql(): string
    {
        return Statement::describe($this->table);
    }

    /**
     * ALTER TABLE ADD COLUMN.
     *
     * @return array<int, mixed>
     */
    public function addColumn(string $column, string $type): array
    {
        return $this->runSql($this->addColumnSql($column, $type));
    }

    /**
     * SQL for ALTER TABLE ADD COLUMN, without sending it.
     */
    public function addColumnSql(string $column, string $type): string
    {
        return Statement::addColumn($this->table, $column, $type);
    }

    /**
     * ALTER TABLE DROP COLUMN.
     *
     * @return array<int, mixed>
     */
    public function dropColumn(string $column): array
    {
        return $this->runSql($this->dropColumnSql($column));
    }

    /**
     * SQL for ALTER TABLE DROP COLUMN, without sending it.
     */
    public function dropColumnSql(string $column): string
    {
        return Statement::dropColumn($this->table, $column);
    }

    /**
     * ALTER TABLE RENAME.
     *
     * @return array<int, mixed>
     */
    public function renameTo(string $name): array
    {
        return $this->runSql($this->renameSql($name));
    }

    /**
     * SQL for ALTER TABLE RENAME, without sending it.
     */
    public function renameSql(string $name): string
    {
        return Statement::rename($this->table, $name);
    }

    /**
     * Rebuild HNSW indexes for this table.
     *
     * @return array<int, mixed>
     */
    public function rebuildKnn(): array
    {
        return $this->runSql($this->rebuildKnnSql());
    }

    /**
     * SQL for ALTER TABLE REBUILD KNN, without sending it.
     */
    public function rebuildKnnSql(): string
    {
        return Statement::rebuildKnn($this->table);
    }

    /**
     * Regenerate embeddings for one auto-embedding column.
     *
     * @return array<int, mixed>
     */
    public function rebuildEmbeddings(string $column): array
    {
        return $this->runSql($this->rebuildEmbeddingsSql($column));
    }

    /**
     * SQL for ALTER TABLE REBUILD EMBEDDINGS, without sending it.
     */
    public function rebuildEmbeddingsSql(string $column): string
    {
        return Statement::rebuildEmbeddings($this->table, $column);
    }

    /**
     * Change API settings of an embedding column.
     *
     * @param  array<string, string|int>  $settings
     * @return array<int, mixed>
     */
    public function modifyColumn(string $column, array $settings): array
    {
        return $this->runSql($this->modifyColumnSql($column, $settings));
    }

    /**
     * SQL for ALTER TABLE MODIFY COLUMN, without sending it.
     *
     * @param  array<string, string|int>  $settings
     */
    public function modifyColumnSql(string $column, array $settings): string
    {
        return Statement::modifyColumn($this->table, $column, $settings);
    }

    /**
     * Ask a conversational question over this table.
     *
     * The table needs an auto-embedding float vector. The model is a CREATE CHAT MODEL name.
     *
     * @return array<string, mixed>
     * @see https://manual.manticoresearch.com/Searching/Conversational_search
     */
    public function chat(string $query, string $model, string $conversation = '', ?string $vectorField = null): array
    {
        $result = $this->client->search(['body' => $this->chatBody($query, $model, $conversation, $vectorField)]);

        return is_array($result) ? $result : [];
    }

    /**
     * JSON body for a conversational /search request, without sending it.
     *
     * @return array{chat: array<string, string>}
     */
    public function chatBody(string $query, string $model, string $conversation = '', ?string $vectorField = null): array
    {
        $chat = [
            'query' => $query,
            'table' => $this->table,
            'model_name' => $model,
        ];
        if ($conversation !== '') {
            $chat['conversation_uuid'] = $conversation;
        }
        if ($vectorField !== null) {
            $chat['vector_field'] = $vectorField;
        }

        return ['chat' => $chat];
    }

    /**
     * SQL for CALL CHAT against this table, without sending it.
     */
    public function chatSql(string $query, string $model, string $conversation = '', ?string $vectorField = null): string
    {
        return Statement::chat($query, $this->table, $model, $conversation, $vectorField);
    }

    /**
     * DROP TABLE, optionally IF EXISTS.
     *
     * @return array<int, mixed>
     */
    public function dropTable(bool $ifExists = false): array
    {
        return $this->runSql($this->dropTableSql($ifExists));
    }

    /**
     * SQL for DROP TABLE, without sending it.
     */
    public function dropTableSql(bool $ifExists = false): string
    {
        return Statement::dropTable($this->table, $ifExists);
    }

    /**
     * Delete every document. WITH RECONFIGURE reloads table settings.
     *
     * @return array<int, mixed>
     */
    public function truncate(bool $withReconfigure = false): array
    {
        return $this->runSql($this->truncateSql($withReconfigure));
    }

    /**
     * SQL for TRUNCATE TABLE, without sending it.
     */
    public function truncateSql(bool $withReconfigure = false): string
    {
        return Statement::truncate($this->table, $withReconfigure);
    }

    /**
     * Force a new disk chunk from the current RAM chunk.
     *
     * @return array<int, mixed>
     */
    public function flushRamchunk(): array
    {
        return $this->runSql($this->flushRamchunkSql());
    }

    /**
     * SQL for FLUSH RAMCHUNK, without sending it.
     */
    public function flushRamchunkSql(): string
    {
        return Statement::flushRamchunk($this->table);
    }

    /**
     * Write the RAM chunk to disk.
     *
     * @return array<int, mixed>
     */
    public function flushTable(): array
    {
        return $this->runSql($this->flushTableSql());
    }

    /**
     * SQL for FLUSH TABLE, without sending it.
     */
    public function flushTableSql(): string
    {
        return Statement::flushTable($this->table);
    }

    /**
     * SHOW CREATE TABLE.
     *
     * @return array<int, mixed>
     */
    public function showCreate(): array
    {
        return $this->runSql($this->showCreateSql());
    }

    /**
     * SQL for SHOW CREATE TABLE, without sending it.
     */
    public function showCreateSql(): string
    {
        return Statement::showCreateTable($this->table);
    }

    /**
     * SHOW TABLE STATUS.
     *
     * @return array<int, mixed>
     */
    public function tableStatus(): array
    {
        return $this->runSql($this->tableStatusSql());
    }

    /**
     * SQL for SHOW TABLE STATUS, without sending it.
     */
    public function tableStatusSql(): string
    {
        return Statement::tableStatus($this->table);
    }

    /**
     * SHOW TABLE SETTINGS.
     *
     * @return array<int, mixed>
     */
    public function tableSettings(): array
    {
        return $this->runSql($this->tableSettingsSql());
    }

    /**
     * SQL for SHOW TABLE SETTINGS, without sending it.
     */
    public function tableSettingsSql(): string
    {
        return Statement::tableSettings($this->table);
    }

    /**
     * EXPLAIN QUERY for a full-text string, without running the search.
     *
     * @return array<int, mixed>
     */
    public function explain(string $query): array
    {
        return $this->runSql($this->explainSql($query));
    }

    /**
     * SQL for EXPLAIN QUERY, without sending it.
     */
    public function explainSql(string $query): string
    {
        return Statement::explain($this->table, $query);
    }

    /**
     * CALL SUGGEST for a misspelled word.
     *
     * @param  array<string, int|string>  $options
     * @return array<int, mixed>
     */
    public function suggest(string $word, array $options = []): array
    {
        return $this->runSql($this->suggestSql($word, $options));
    }

    /**
     * SQL for CALL SUGGEST, without sending it.
     *
     * @param  array<string, int|string>  $options
     */
    public function suggestSql(string $word, array $options = []): string
    {
        return Statement::suggest($this->table, $word, $options);
    }

    /**
     * CALL QSUGGEST for a query-level spelling suggestion.
     *
     * @param  array<string, int|string>  $options
     * @return array<int, mixed>
     */
    public function qsuggest(string $word, array $options = []): array
    {
        return $this->runSql($this->qsuggestSql($word, $options));
    }

    /**
     * SQL for CALL QSUGGEST, without sending it.
     *
     * @param  array<string, int|string>  $options
     */
    public function qsuggestSql(string $word, array $options = []): string
    {
        return Statement::qsuggest($this->table, $word, $options);
    }

    /**
     * CALL KEYWORDS to see how the table tokenizes text.
     *
     * @param  array<string, int|string>  $options
     * @return array<int, mixed>
     */
    public function keywords(string $text, array $options = []): array
    {
        return $this->runSql($this->keywordsSql($text, $options));
    }

    /**
     * SQL for CALL KEYWORDS, without sending it.
     *
     * @param  array<string, int|string>  $options
     */
    public function keywordsSql(string $text, array $options = []): string
    {
        return Statement::keywords($this->table, $text, $options);
    }

    /**
     * CALL SNIPPETS for text that did not come from a search hit.
     *
     * @param  array<string, int|string>  $options
     * @return array<int, mixed>
     */
    public function snippets(string $data, string $query, array $options = []): array
    {
        return $this->runSql($this->snippetsSql($data, $query, $options));
    }

    /**
     * SQL for CALL SNIPPETS, without sending it.
     *
     * @param  array<string, int|string>  $options
     */
    public function snippetsSql(string $data, string $query, array $options = []): string
    {
        return Statement::snippets($this->table, $data, $query, $options);
    }

    /**
     * Queue compaction of this RT, distributed, or sharded table (`OPTIMIZE TABLE`).
     *
     * Merges disk chunks and drops documents already deleted. `cutoff` is how many
     * disk chunks to keep. `sync` waits until the merge finishes; distributed tables require it.
     * Automatic compaction never goes below two chunks unless cutoff is set explicitly.
     *
     * @param  array{cutoff?: int, sync?: int|bool}  $options
     * @return array<int, mixed>
     * @see https://manual.manticoresearch.com/Securing_and_compacting_a_table/Compacting_a_table
     */
    public function optimize(array $options = []): array
    {
        $result = $this->client->sql($this->optimizeSql($options), true);

        return is_array($result) ? $result : [];
    }

    /**
     * SQL for compacting this table, without sending it.
     *
     * @param  array{cutoff?: int, sync?: int|bool}  $options
     */
    public function optimizeSql(array $options = []): string
    {
        $sql = 'OPTIMIZE TABLE '.$this->quoteIdentifier($this->table);

        if ($options === []) {
            return $sql;
        }

        $parts = [];
        foreach ($options as $name => $value) {
            if (is_bool($value)) {
                $value = (int) $value;
            }
            $parts[] = $name.'='.$value;
        }

        return $sql.' OPTION '.implode(', ', $parts);
    }

    /**
     * Suggest completions for a query prefix.
     *
     * @return array<int, mixed>
     */
    public function autocomplete(string $query): array
    {
        $result = $this->client->autocomplete([
            'body' => $this->autocompleteBody($query),
        ]);

        return is_array($result) ? $result : [];
    }

    /**
     * Run the search and return hits as a collection of models or objects.
     *
     * @return Collection<int, object>
     */
    public function get($columns = null): Collection
    {
        if ($columns !== null) {
            $this->select($columns);
        }

        $this->lastResult = $this->runSearch();

        $items = [];
        foreach ($this->lastResult as $hit) {
            if (! $hit instanceof ResultHit) {
                continue;
            }
            $items[] = $this->hydrateHit($hit);
        }

        return collect($items);
    }

    /**
     * Return the first hit, or null when the search is empty.
     */
    public function first($columns = null): mixed
    {
        $this->limit(1);
        $items = $this->get($columns);

        return $items->first();
    }

    /**
     * Find one document by its primary key.
     */
    public function find(int|string $id): mixed
    {
        return $this->where($this->modelClass
            ? (new $this->modelClass)->getKeyName()
            : 'id', $id)->first();
    }

    /**
     * Return a single column from the first hit.
     */
    public function value(string $column): mixed
    {
        $row = $this->first([$column]);
        if ($row === null) {
            return null;
        }

        return is_array($row) ? ($row[$column] ?? null) : data_get($row, $column);
    }

    /**
     * Return one column from every hit.
     *
     * @return Collection<int, mixed>
     */
    public function pluck(string $column): Collection
    {
        return $this->get()->pluck($column);
    }

    /**
     * Total number of matches reported by the server (`hits.total`).
     */
    public function count(): int
    {
        $this->get();

        return (int) ($this->lastResult?->getTotal() ?? 0);
    }

    /**
     * Run the search and return the official ResultSet without hydrating models.
     */
    public function exec(): ResultSet
    {
        $this->lastResult = $this->runSearch();

        return $this->lastResult;
    }

    /**
     * ResultSet from the last get(), count(), or exec() call.
     */
    public function lastResult(): ?ResultSet
    {
        return $this->lastResult;
    }

    /**
     * Escape a value for use inside a MATCH() / query_string expression.
     */
    public static function escapeMatch(string $value): string
    {
        return Table::escape($value);
    }

    /**
     * Forward unknown calls to the official Search object and keep the fluent wrapper.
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

    /**
     * Quote a table name for SQL.
     */
    /**
     * POST /search using the same body as toSearchBody().
     */
    protected function runSearch(): ResultSet
    {
        $response = $this->client->search(['body' => $this->toSearchBody()], true);

        return new ResultSet($response);
    }

    /**
     * Send one SQL statement and return the /sql payload.
     *
     * @return array<int, mixed>
     */
    protected function runSql(string $sql): array
    {
        $result = $this->client->sql($sql, true);

        return is_array($result) ? $result : [];
    }

    protected function quoteIdentifier(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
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
        $distance = $hit->getKnnDist();
        if ($distance !== null) {
            $data['_knn_dist'] = $distance;
        }

        return (object) $data;
    }
}
