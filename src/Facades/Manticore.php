<?php

declare(strict_types=1);

namespace Annexhack\Manticore\Facades;

use Annexhack\Manticore\ManticoreManager;
use Illuminate\Support\Facades\Facade;

/**
 * HTTP client facade (manticoresoftware/manticoresearch-php).
 *
 * @method static \Manticoresearch\Client client()
 * @method static ManticoreManager connection(string|int|null $name = null, ?int $timeout = null)
 * @method static string getDefaultConnection()
 * @method static \Manticoresearch\Table table(string $name)
 * @method static \Manticoresearch\Search search(string $table)
 * @method static array sql(string $query, bool $raw = true)
 * @method static string escapeMatch(string $value)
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
