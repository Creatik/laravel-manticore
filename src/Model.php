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

    protected mixed $score = null;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(array $attributes = [])
    {
        $this->fill($attributes);
    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function getConnectionName(): ?string
    {
        return $this->connection;
    }

    public function getKeyName(): string
    {
        return $this->primaryKey;
    }

    public function getKey(): mixed
    {
        return $this->attributes[$this->primaryKey] ?? null;
    }

    public function getScore(): mixed
    {
        return $this->score;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function fill(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            $this->attributes[$key] = $value;
        }

        return $this;
    }

    public function setScore(mixed $score): static
    {
        $this->score = $score;

        return $this;
    }

    public static function newFromHit(ResultHit $hit): static
    {
        $data = $hit->getData();
        if (! is_array($data)) {
            $data = [];
        }

        $model = new static($data);
        $model->attributes[$model->primaryKey] = $hit->getId();
        $model->score = $hit->getScore();

        return $model;
    }

    /**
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

    public function newQuery(): Query
    {
        /** @var ManticoreManager $manager */
        $manager = app(ManticoreManager::class);

        if ($this->connection !== null) {
            $manager = $manager->connection($this->connection);
        }

        return $manager->query($this->getTable())->as(static::class);
    }

    public static function query(): Query
    {
        return (new static)->newQuery();
    }

    /**
     * @return Collection<int, static>
     */
    public static function all(): Collection
    {
        return static::query()->get();
    }

    public static function find(int|string $id): ?static
    {
        return static::query()->find($id);
    }

    /**
     * @param  array<int, mixed>  $parameters
     */
    public static function __callStatic(string $method, array $parameters): mixed
    {
        return static::query()->{$method}(...$parameters);
    }

    public function __get(string $key): mixed
    {
        if ($key === 'score') {
            return $this->score;
        }

        return $this->attributes[$key] ?? null;
    }

    public function __isset(string $key): bool
    {
        if ($key === 'score') {
            return $this->score !== null;
        }

        return array_key_exists($key, $this->attributes);
    }

    public function __set(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function offsetExists(mixed $offset): bool
    {
        return $this->__isset((string) $offset);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->__get((string) $offset);
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->__set((string) $offset, $value);
    }

    public function offsetUnset(mixed $offset): void
    {
        unset($this->attributes[(string) $offset]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = $this->attributes;
        if ($this->score !== null) {
            $data['_score'] = $this->score;
        }

        return $data;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
