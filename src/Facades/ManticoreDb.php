<?php

declare(strict_types=1);

namespace Creatik\Manticore\Facades;

use Creatik\Manticore\Query;
use Creatik\Manticore\QueryBuilderManager;
use Illuminate\Support\Facades\Facade;

/**
 * Laravel Query facade (same HTTP engine as Manticore::query).
 *
 * @method static Query table(string $name)
 * @method static Query index(string $name)
 * @method static Query query(string $table)
 * @method static array sql(string $sql, bool $raw = true)
 * @method static \Creatik\Manticore\ManticoreManager connection(?string $name = null)
 * @method static string getDefaultConnection()
 * @method static void setDefaultConnection(string $name)
 * @method static void forgetConnections()
 * @method static void configure()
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
