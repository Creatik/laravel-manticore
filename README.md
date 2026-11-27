# Laravel Manticore

Laravel-обёртка над официальным HTTP-клиентом
[`manticoresoftware/manticoresearch-php`](https://github.com/manticoresoftware/manticoresearch-php)
с синтаксисом в духе Eloquent: `Model` / `Query` → `Collection`.

Поведение поиска — по [документации Manticore](https://manual.manticoresearch.com/)
(HTTP JSON: `query_string`, filters, sort, limit, facets).

## Требования

- PHP `^8.1` (включая 8.5)
- Laravel `10.x` – `13.x`
- Расширения `ext-json`, `ext-mbstring`, `ext-pdo`
- Manticore Search с HTTP API (порт `9308`)

## Установка

```bash
composer require drashupkin/laravel-manticore
```

Из Gitea:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "ssh://git@gitea.voltag.ru:2222/drashupkin/laravel-manticore.git"
        }
    ]
}
```

```bash
php artisan vendor:publish --tag=manticore-config
```

## Конфигурация (HTTP)

```php
'http' => [
    'default' => env('MANTICORE_HTTP_CONNECTION', 'default'),
    'connections' => [
        'default' => [
            'host' => env('MANTICORE_HTTP_HOST', '127.0.0.1'),
            'port' => (int) env('MANTICORE_HTTP_PORT', 9308),
            'timeout' => (int) env('MANTICORE_HTTP_TIMEOUT', 10),
            'prefix' => env('MANTICORE_PREFIX', ''),
            'force_prefix' => (bool) env('MANTICORE_FORCE_PREFIX', false),
            'username' => env('MANTICORE_HTTP_USER'),
            'password' => env('MANTICORE_HTTP_PASS'),
        ],
    ],
],
```

Префикс `?catalog` → `{prefix}catalog`.

## Использование

### Model (рекомендуется)

```php
use Creatik\Manticore\Model;

class Catalog extends Model
{
    protected string $table = '?catalog';
}

$items = Catalog::query()
    ->select(['voltagnumber', 'mnfr', 'sef'])
    ->match('колодки')                 // query_string / MATCH syntax
    ->where('show_in_catalog', 1)      // equals filter
    ->whereIn('status', [1, 2])
    ->orderByDesc('weight()')
    ->limit(10)
    ->get();                           // Collection<Catalog>

$one = Catalog::match('bosch')->first();
```

### Без модели

```php
use Creatik\Manticore\Facades\Manticore;
use Creatik\Manticore\Facades\ManticoreDb;

$rows = Manticore::query('?catalog')
    ->match('колодки')
    ->where('show_in_catalog', 1)
    ->limit(10)
    ->get(); // Collection of stdClass

// Алиас того же HTTP Query (BC для CRM)
ManticoreDb::table('?catalog')->match('колодки')->get();
```

### Low-level официальный клиент

```php
$client = Manticore::client();          // \Manticoresearch\Client
$table  = Manticore::table('catalog');  // \Manticoresearch\Table
$sql    = Manticore::sql('SHOW TABLES');
$safe   = Manticore::escapeMatch('foo(bar)');
```

Отладка без сети: `->toSearchBody()` возвращает JSON body для `POST /search`.

## Миграция

1. Импорты: `Creatik\Manticore\Facades\Manticore` / `ManticoreDb`, модели из `Creatik\Manticore\Model`.
2. Предпочтительный терминал — `get()` → `Collection`. `exec()` отдаёт официальный `ResultSet`.
3. Старый PDO QueryBuilder в `src/QueryBuilder/` не является публичным API.

## Тесты

```bash
composer install
vendor/bin/phpunit
```

## Лицензия

MIT. Исторический код в `src/QueryBuilder/` из
`avadim/manticore-query-builder-php` — см. `LICENSE-AVADIM-QUERY-BUILDER` и `NOTICE.md`.
