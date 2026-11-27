<?php

declare(strict_types=1);

namespace Annexhack\Manticore\Facades;

use Annexhack\Manticore\QueryBuilderManager;
use Illuminate\Support\Facades\Facade;

/**
 * Query builder facade (built into this package).
 *
 * @method static \Annexhack\Manticore\QueryBuilder\Connection connection(?string $name = null)
 * @method static \Annexhack\Manticore\QueryBuilder\Query table(string $name)
 * @method static \Annexhack\Manticore\QueryBuilder\Query index(string $name)
 * @method static \Annexhack\Manticore\QueryBuilder\Query sql(string $sql)
 * @method static array showTables(?string $pattern = null)
 * @method static bool hasTable(string $name)
 * @method static array tableStatus(string $tableName)
 * @method static array tableSettings(string $tableName)
 * @method static array tableDescribe(string $tableName)
 * @method static array describe(string $tableName)
 * @method static \Annexhack\Manticore\QueryBuilder\ResultSet create(string $name, mixed $schema, ?array $options = [])
 * @method static \Annexhack\Manticore\QueryBuilder\ResultSet createIfNotExists(string $name, mixed $schema, ?array $options = [])
 * @method static \Annexhack\Manticore\QueryBuilder\ResultSet drop(string $name, ?bool $ifExists = false)
 * @method static \Annexhack\Manticore\QueryBuilder\ResultSet dropIfExists(string $name)
 * @method static void setLogger(mixed $logger)
 * @method static array currentConfig()
 * @method static string getDefaultConnection()
 * @method static void setDefaultConnection(string $name)
 *
 * @see QueryBuilderManager
 */
class ManticoreDb extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return QueryBuilderManager::class;
    }
}
