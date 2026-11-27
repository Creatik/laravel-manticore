# Laravel Manticore

Один Laravel-пакет вместо двух: официальный HTTP-клиент Manticore Search и удобный
query builder под одной крышей.

Пакет содержит:

- [`manticoresoftware/manticoresearch-php`](https://github.com/manticoresoftware/manticoresearch-php) —
  HTTP JSON API (порт `9308`), фасад `Manticore`;
- встроенный query builder через ManticoreQL/MySQL-протокол (порт `9306`), фасад
  `ManticoreDb`. Код перенесён в `src/QueryBuilder/` из MIT-пакета
  [`avadim/manticore-query-builder-php`](https://github.com/aVadim483/manticore-query-builder-php),
  поэтому отдельная Composer-зависимость больше не нужна;
- Laravel-обвязку (service provider, config, facades), которая раньше жила в отдельном
  форке `avadim/manticore-query-builder-laravel`.

## Требования

- PHP `^8.1` (включая 8.5)
- Laravel `10.x` – `13.x`
- Расширения `ext-json`, `ext-mbstring`, `ext-pdo`
- Manticore Search с включёнными HTTP (`9308`) и MySQL (`9306`) интерфейсами

## Установка

### Из Packagist

```bash
composer require drashupkin/laravel-manticore
```

### Из приватного Git-репозитория (Gitea/GitHub)

Добавьте репозиторий в `composer.json` приложения:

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
composer require drashupkin/laravel-manticore
```

### Локально, без публикации

```json
{
    "repositories": [
        {
            "type": "path",
            "url": "../manticore",
            "options": {
                "symlink": true
            }
        }
    ]
}
```

```bash
composer require drashupkin/laravel-manticore:@dev
```

Service provider и алиасы фасадов подключаются автоматически (Laravel package discovery).

Опубликовать конфиг:

```bash
php artisan vendor:publish --tag=manticore-config
```

## Конфигурация

`config/manticore.php` состоит из двух независимых секций.

### Query builder — `ManticoreDb` (порт 9306)

```php
'defaultConnection' => env('MANTICORE_CONNECTION', 'default'),

'connections' => [
    'default' => [
        'host' => env('MANTICORE_HOST', env('MANTICORE_MYSQL_HOST', '127.0.0.1')),
        'port' => (int) env('MANTICORE_PORT', env('MANTICORE_MYSQL_PORT', 9306)),
        'username' => env('MANTICORE_USER'),
        'password' => env('MANTICORE_PASS'),
        'timeout' => (int) env('MANTICORE_TIMEOUT', 5),
        'prefix' => '',
        'force_prefix' => false,
    ],
],
```

### HTTP-клиент — `Manticore` (порт 9308)

```php
'http' => [
    'default' => env('MANTICORE_HTTP_CONNECTION', 'default'),

    'connections' => [
        'default' => [
            'host' => env('MANTICORE_HTTP_HOST', '127.0.0.1'),
            'port' => (int) env('MANTICORE_HTTP_PORT', 9308),
            'timeout' => (int) env('MANTICORE_HTTP_TIMEOUT', 10),
            'connect_timeout' => (int) env('MANTICORE_HTTP_CONNECT_TIMEOUT', 10),
            'username' => env('MANTICORE_HTTP_USER'),
            'password' => env('MANTICORE_HTTP_PASS'),
        ],
    ],
],
```

Переменные окружения:

| Переменная | Значение по умолчанию | Назначение |
|---|---|---|
| `MANTICORE_CONNECTION` | `default` | Соединение query builder'а по умолчанию |
| `MANTICORE_HOST` | `127.0.0.1` | Хост MySQL-протокола |
| `MANTICORE_PORT` | `9306` | Порт MySQL-протокола |
| `MANTICORE_USER` | — | Логин |
| `MANTICORE_PASS` | — | Пароль |
| `MANTICORE_TIMEOUT` | `5` | Таймаут query builder'а |
| `MANTICORE_HTTP_HOST` | `127.0.0.1` | Хост HTTP API |
| `MANTICORE_HTTP_PORT` | `9308` | Порт HTTP API |
| `MANTICORE_HTTP_TIMEOUT` | `10` | Таймаут HTTP-запроса |
| `MANTICORE_HTTP_CONNECT_TIMEOUT` | `10` | Таймаут подключения |
| `MANTICORE_HTTP_USER` / `MANTICORE_HTTP_PASS` | — | Basic Auth |
| `MANTICORE_LOGGING` | `false` | Передавать `Log` в оба клиента |

> Для обратной совместимости query builder понимает старые имена
> `MANTICORE_MYSQL_HOST` / `MANTICORE_MYSQL_PORT` и плоскую секцию
> `mysql-connection`, а HTTP-клиент — старую плоскую секцию `connection`.

## Использование

### Query builder (основной путь для поиска и каталога)

Инициализация больше не нужна: провайдер сам передаёт конфиг в builder при старте.

```php
use Creatik\Manticore\Facades\ManticoreDb;

// Типичный запрос каталога (crm.voltag.ru): префикс из connections.*.prefix
$result = ManticoreDb::table('?catalog')
    ->select(['voltagnumber', 'mnfr', 'sef'])
    ->match('колодки')
    ->andWhere('show_in_catalog = 1')
    ->orderByDesc('weight()')
    ->limit(10)
    ->exec();

$rows = $result->result(); // массив строк
$sql  = ManticoreDb::table('?catalog')->match('колодки')->limit(10)->toSql();

$tables = ManticoreDb::showTables();
```

Явное соединение:

```php
$rows = ManticoreDb::connection('archive')
    ->table('catalog')
    ->where('mnfr', 'BOSCH')
    ->exec()
    ->result();
```

### HTTP-клиент (официальный клиент)

```php
use Creatik\Manticore\Facades\Manticore;

$client = Manticore::client();                       // \Manticoresearch\Client
$table  = Manticore::table('catalog');               // \Manticoresearch\Table
$search = Manticore::search('catalog');              // \Manticoresearch\Search

$rows = Manticore::sql('SELECT * FROM catalog LIMIT 10'); // array
$safe = Manticore::escapeMatch('foo(bar)');               // foo\(bar\)
```

Таймаут на конкретный вызов и именованные соединения:

```php
$fast = Manticore::connection(3);              // только таймаут
$bi   = Manticore::connection('analytics', 5); // имя соединения + таймаут
```

### Сервисы вместо фасадов

```php
use Creatik\Manticore\ManticoreManager;
use Creatik\Manticore\QueryBuilderManager;

public function __construct(
    private ManticoreManager $manticore,
    private QueryBuilderManager $db,
) {
}
```

## Миграция с двух пакетов

1. Удалите из `composer.json` приложения запись репозитория
   `avadim/manticore-query-builder-laravel` и оба пакета avadim:

   ```bash
   composer remove avadim/manticore-query-builder-laravel
   composer remove avadim/manticore-query-builder-php
   ```

   Query builder теперь поставляется внутри `drashupkin/laravel-manticore`.
   `manticoresoftware/manticoresearch-php` удалять не нужно — он остаётся
   зависимостью пакета.

2. Подключите новый пакет (см. «Установка») и выполните:

   ```bash
   composer update drashupkin/laravel-manticore
   ```

3. Замените импорты:

   ```php
   // было
   use avadim\Manticore\QueryBuilder\Builder as ManticoreDb;

   // стало
   use Creatik\Manticore\Facades\ManticoreDb;
   ```

   Если нужен прямой доступ к классу builder'а:

   ```php
   use Creatik\Manticore\QueryBuilder\Builder as ManticoreDb;
   ```

4. Уберите ручную инициализацию — она больше не нужна:

   ```php
   ManticoreDb::init(config('manticore')); // можно удалить
   ```

5. Если использовался самописный `App\Services\Manticore\ManticoreManager`
   и фасад `App\Facades\Manticore`, замените их на
   `Creatik\Manticore\Facades\Manticore` / `Creatik\Manticore\ManticoreManager`.
   API совместим: `client()`, `connection(int $timeout)`, `table()`, `search()`,
   `sql()`, `escapeMatch()`.

Существующий `config/manticore.php` перезаписывать не обязательно. Пакет добавляет
только недостающие ключи (`http`, `logging`) и не трогает ваши
`connections`, `connection`, `catalog_index`, `vector` и прочие секции.

## Структура пакета

```text
src/
├── ManticoreServiceProvider.php   # регистрация сервисов и публикация конфига
├── ManticoreManager.php           # официальный HTTP-клиент (фасад Manticore)
├── QueryBuilderManager.php        # Laravel-обвязка query builder'а (фасад ManticoreDb)
├── Facades/
│   ├── Manticore.php
│   └── ManticoreDb.php
└── QueryBuilder/                  # перенесённый query builder
    ├── Builder.php
    ├── Connection.php
    ├── Query.php
    ├── Parser.php
    ├── ResultSet.php
    ├── Facet.php
    ├── QueryCondition.php
    ├── QueryConditionSet.php
    ├── Client/PDOClient.php
    └── Schema/
        ├── SchemaColumn.php
        └── SchemaTable.php
```

## Тесты

```bash
composer install
vendor/bin/phpunit
```

## Лицензия

MIT. Код в `src/QueryBuilder/` происходит из
`avadim/manticore-query-builder-php` (MIT, Mark Jones / Vadim Shemarov) —
см. `LICENSE-AVADIM-QUERY-BUILDER` и `NOTICE.md`.
