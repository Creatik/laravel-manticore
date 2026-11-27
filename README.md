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
composer require creatik/laravel-manticore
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
use Creatik\Manticore\Functions\Geo;
use Creatik\Manticore\Functions\Math;
use Creatik\Manticore\Functions\Rank;
use Creatik\Manticore\Functions\Strings;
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

Catalog::query()
    ->expression('boost', Math::sqrt('weight').' * '.Math::abs('rating'))
    ->orderByDesc('boost')
    ->get();

// ASIN/ACOS/ATAN/TAN/RADIANS/DEGREES/PI в Manticore нет —
// Math::asin() и остальные подставляют эквиваленты из мануала.

Catalog::query()
    ->match('колодки')
    ->expression('rank', Rank::bm25a(1.2, 0.75))
    ->ranker('1')
    ->orderByDesc('rank')
    ->get();

Catalog::query()
    ->expression('dist', Geo::distance('lat', 'lon', 51.5074, -0.1278, ['in' => 'deg', 'out' => 'km']))
    ->where('dist', '<=', 3) // GEODIST() нельзя писать прямо в WHERE
    ->orderBy('dist')
    ->expression('label', Strings::concat(Strings::toString('id'), ' ', 'title'))
    ->get();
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

Сжатие RT-таблицы (слияние disk chunks и вычищение удалённых документов):

```php
Catalog::query()->optimize(['cutoff' => 4, 'sync' => true]);
// OPTIMIZE TABLE `catalog` OPTION cutoff=4, sync=1
```

`sync` обязателен для distributed-таблиц. Без явного `cutoff` автосжатие не опускается ниже двух chunks.

Векторный и гибридный поиск:

```php
use Creatik\Manticore\Functions\Vector;

Catalog::query()->createTableSql([
    'title' => 'text',
    'image_vector' => Vector::column(['dims' => 4, 'similarity' => 'cosine']),
]);

Catalog::query()
    ->match('колодки')
    ->knn('image_vector', [0.1, 0.2, 0.3, 0.4], 10, ['ef' => 200])
    ->fusion(['rank_constant' => 10]);

Catalog::query()->hybrid('machine learning', 'embedding');
Catalog::query()->chat('Что такое векторный поиск?', 'assistant');
```

KNN, join, группировка и страницы:

```php
Catalog::query()
    ->knn('image_vector', [0.1, 0.2, 0.3], 10)
    ->whereNull('deleted_at')
    ->whereNotIn('status', [0])
    ->join('vendors', 'vendor_id', 'id')
    ->groupBy('brand', 10)
    ->scroll()
    ->paginate(20, 1);

$product->save();   // insert или replace
$product->delete();
```

`$casts` на модели: `int`, `float`, `bool`, `string`, `array`, `json`. `bool` уходит в индекс как `0`/`1`.

Контракт HTTP — [OpenAPI manticore.yml](https://raw.githubusercontent.com/manticoresoftware/openapi/master/manticore.yml):

| OpenAPI | Laravel |
|---|---|
| `POST /search` | `match()->where()->get()` / `toSearchBody()` |
| `POST /insert` | `insert($doc, $id)` / `Model::create()` |
| `POST /replace` | `replace($doc, $id)` |
| `POST /update` | `update($doc, $id)` или `where(...)->update($doc)` |
| `POST /delete` | `delete($id)` или `where(...)->delete()` |
| `POST /bulk` | `bulk([...])` смесь insert/update/delete/replace, `insertMany([...])` |
| `POST /{table}/_update/{id}` | `updatePartial($id, $doc)` |
| `POST /pq/{table}/search` | `percolate($document)` |
| `POST /sql` | `Manticore::sql()`, `createTable()`, `describe()`, `truncate()`, `explain()`, `suggest()` |
| `POST /autocomplete` | `autocomplete($prefix)` |
| `POST /token` | `Manticore::token()` |
| `POST /pq/{table}/doc` | `percolateRule($rule, $id)` |

Схема и служебные команды собираются в SQL и уходят в `POST /sql`. Строку без сети даёт парный метод `*Sql()`, например `createTableSql()`.

```php
Catalog::query()->createTableSql([
    'title' => ['type' => 'text', 'options' => ['indexed', 'stored']],
    'price' => 'float',
], ['morphology' => 'stem_en']);
```

## Миграция

1. Импорты: `Creatik\Manticore\Facades\Manticore` / `ManticoreDb`, модели из `Creatik\Manticore\Model`.
2. Предпочтительный терминал — `get()` → `Collection`. `exec()` отдаёт официальный `ResultSet`.
## Тесты

```bash
composer install
vendor/bin/phpunit
```

## Лицензия

MIT.
