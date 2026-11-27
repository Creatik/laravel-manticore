<?php

declare(strict_types=1);

namespace Creatik\Manticore;

use ArrayAccess;
use Illuminate\Support\Collection;
use JsonSerializable;
use Manticoresearch\ResultHit;

/**
 * Eloquent-like document model backed by the official Manticore HTTP client.
 *
 * @implements ArrayAccess<string, mixed>
 */
abstract class Model implements ArrayAccess, JsonSerializable
{
    protected string $table = '';

    protected ?string $connection = null;

    protected string $primaryKey = 'id';

    /** @var array<string, mixed> */
    protected array $attributes = [];

    /**
     * Attribute casts: int, float, bool, string, array, json.
     *
     * @var array<string, string>
     */
    protected array $casts = [];

    protected mixed $score = null;

    /**
     * Distance from the query vector. Present only on KNN and hybrid hits.
     */
    protected ?float $knnDistance = null;

    /**
     * Whether this document was loaded from Manticore or already saved.
     */
    protected bool $exists = false;

    /**
     * Create a document in memory. This does not write to Manticore.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        $this->fill($attributes);
    }

    /**
     * Table name, including an optional "?" prefix placeholder.
     */
    public function getTable(): string
    {
        return $this->table;
    }

    /**
     * Named HTTP connection, or null for the default.
     */
    public function getConnectionName(): ?string
    {
        return $this->connection;
    }

    /**
     * Attribute used as the document id.
     */
    public function getKeyName(): string
    {
        return $this->primaryKey;
    }

    /**
     * Document id, or null when it has not been set.
     */
    public function getKey(): mixed
    {
        return $this->attributes[$this->primaryKey] ?? null;
    }

    /**
     * Search score from the last hit, if this model was hydrated from a search.
     */
    public function getScore(): mixed
    {
        return $this->score;
    }

    /**
     * Merge attributes into the in-memory document.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function fill(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            $this->attributes[$key] = $this->castAttribute($key, $value);
        }

        return $this;
    }

    /**
     * Store the search score returned with the hit.
     */
    public function setScore(mixed $score): static
    {
        $this->score = $score;

        return $this;
    }

    /**
     * Distance to the query vector, or null when the hit is not from KNN.
     */
    public function getKnnDistance(): ?float
    {
        return $this->knnDistance;
    }

    /**
     * Hydrate a model from an official search hit (`_id`, `_score`, `_source`).
     */
    public static function newFromHit(ResultHit $hit): static
    {
        $data = $hit->getData();
        if (! is_array($data)) {
            $data = [];
        }

        $model = new static($data);
        $model->attributes[$model->primaryKey] = $hit->getId();
        $model->score = $hit->getScore();
        $model->knnDistance = $hit->getKnnDist();
        $model->exists = true;

        return $model;
    }

    /**
     * Hydrate a model from a plain attribute array.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function newFromArray(array $attributes, mixed $score = null): static
    {
        $model = new static($attributes);
        if ($score !== null) {
            $model->score = $score;
        }

        return $model;
    }

    /**
     * Start a query for this model's table and connection.
     */
    public function newQuery(): Query
    {
        /** @var ManticoreManager $manager */
        $manager = app(ManticoreManager::class);

        if ($this->connection !== null) {
            $manager = $manager->connection($this->connection);
        }

        return $manager->query($this->getTable())->as(static::class);
    }

    /**
     * Start a query for the model table.
     */
    public static function query(): Query
    {
        return (new static)->newQuery();
    }

    /**
     * Return every document in the table.
     *
     * @return Collection<int, static>
     */
    public static function all(): Collection
    {
        return static::query()->get();
    }

    /**
     * Find a document by its primary key.
     */
    public static function find(int|string $id): ?static
    {
        return static::query()->find($id);
    }

    /**
     * Insert a new document into the model table.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function create(array $attributes, int $id = 0): array
    {
        $model = new static($attributes);
        if ($id !== 0) {
            $model->attributes[$model->primaryKey] = $id;
        }

        return $model->save();
    }

    /**
     * Whether the document already exists in the table.
     */
    public function exists(): bool
    {
        return $this->exists;
    }

    /**
     * Insert this document, or replace it when it was loaded from a search.
     *
     * @return array<string, mixed>
     */
    public function save(): array
    {
        $id = (int) ($this->getKey() ?? 0);
        $doc = $this->attributesForWrite();
        unset($doc[$this->primaryKey]);

        if ($this->exists && $id !== 0) {
            $result = $this->newQuery()->replace($doc, $id);
        } else {
            $result = $this->newQuery()->insert($doc, $id);
            if (isset($result['id'])) {
                $this->attributes[$this->primaryKey] = $result['id'];
            }
        }

        $this->exists = true;

        return $result;
    }

    /**
     * Delete this document by its primary key.
     *
     * @return array<string, mixed>
     */
    public function delete(): array
    {
        $id = $this->getKey();
        if ($id === null || $id === '') {
            throw new \RuntimeException('Cannot delete a Manticore document without an id.');
        }

        $result = $this->newQuery()->delete((int) $id);
        $this->exists = false;

        return $result;
    }

    /**
     * Forward static calls such as `Catalog::where()` to a new query.
     *
     * @param  array<int, mixed>  $parameters
     */
    public static function __callStatic(string $method, array $parameters): mixed
    {
        return static::query()->{$method}(...$parameters);
    }

    /**
     * Read an attribute, or the search score when the key is `score`.
     */
    public function __get(string $key): mixed
    {
        if ($key === 'score') {
            return $this->score;
        }

        return $this->attributes[$key] ?? null;
    }

    /**
     * Whether an attribute (or the search score) is present.
     */
    public function __isset(string $key): bool
    {
        if ($key === 'score') {
            return $this->score !== null;
        }

        return array_key_exists($key, $this->attributes);
    }

    /**
     * Set an in-memory attribute. This does not write to Manticore.
     */
    public function __set(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    /**
     * Whether the document has the given attribute.
     */
    public function offsetExists(mixed $offset): bool
    {
        return $this->__isset((string) $offset);
    }

    /**
     * Read an attribute by array access.
     */
    public function offsetGet(mixed $offset): mixed
    {
        return $this->__get((string) $offset);
    }

    /**
     * Set an attribute by array access.
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->__set((string) $offset, $value);
    }

    /**
     * Remove an in-memory attribute.
     */
    public function offsetUnset(mixed $offset): void
    {
        unset($this->attributes[(string) $offset]);
    }

    /**
     * Attributes plus `_score` when a search score is present.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = $this->attributes;
        if ($this->score !== null) {
            $data['_score'] = $this->score;
        }
        if ($this->knnDistance !== null) {
            $data['_knn_dist'] = $this->knnDistance;
        }

        return $data;
    }

    /**
     * JSON representation of the document.
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Cast a value read from Manticore into the PHP type declared in $casts.
     */
    protected function castAttribute(string $key, mixed $value): mixed
    {
        return match ($this->casts[$key] ?? null) {
            'int', 'integer' => (int) $value,
            'float', 'double', 'real' => (float) $value,
            'bool', 'boolean' => (bool) $value,
            'string' => (string) $value,
            'array', 'json' => is_string($value) ? json_decode($value, true) : $value,
            default => $value,
        };
    }

    /**
     * Attributes ready to send, with bools stored as 0 or 1.
     *
     * @return array<string, mixed>
     */
    protected function attributesForWrite(): array
    {
        $doc = [];
        foreach ($this->attributes as $key => $value) {
            $doc[$key] = match ($this->casts[$key] ?? null) {
                'bool', 'boolean' => (int) (bool) $value,
                'int', 'integer' => (int) $value,
                'float', 'double', 'real' => (float) $value,
                default => $value,
            };
        }

        return $doc;
    }
}
