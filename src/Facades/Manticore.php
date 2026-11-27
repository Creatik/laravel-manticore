<?php

declare(strict_types=1);

namespace Creatik\Manticore\Facades;

use Creatik\Manticore\ManticoreManager;
use Creatik\Manticore\Query;
use Illuminate\Support\Facades\Facade;

/**
 * Official HTTP client + Laravel Query facade.
 *
 * @method static \Manticoresearch\Client client()
 * @method static ManticoreManager connection(string|int|null $name = null, ?int $timeout = null)
 * @method static string getDefaultConnection()
 * @method static Query query(string $table)
 * @method static \Manticoresearch\Table table(string $name)
 * @method static \Manticoresearch\Search search(string $table)
 * @method static array sql(string $query, bool $raw = true)
 * @method static string escapeMatch(string $value)
 * @method static mixed token(array $body = [])
 *
 * @see ManticoreManager
 */
class Manticore extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ManticoreManager::class;
    }
}
