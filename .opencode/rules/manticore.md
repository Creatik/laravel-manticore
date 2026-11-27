# Правила проекта drashupkin/laravel-manticore

Цель проекта: лучшая обёртка Manticore Search для Laravel — один Composer-пакет,
который закрывает оба способа работы с Manticore (официальный HTTP-клиент и
fluent query builder) без внешних пакетов avadim.

## Структура

```text
src/
├── ManticoreServiceProvider.php   # провайдер: регистрация, mergeConfigFrom, publishes
├── ManticoreManager.php           # официальный HTTP-клиент (фасад Manticore)
├── QueryBuilderManager.php        # Laravel-обвязка query builder'а (фасад ManticoreDb)
├── Facades/
│   ├── Manticore.php              # HTTP-клиент
│   └── ManticoreDb.php            # query builder
└── QueryBuilder/                  # встроенный query builder (порт avadim, MIT)
    ├── Builder.php                # статический вход: init/connection/table/sql
    ├── Connection.php
    ├── Query.php
    ├── Parser.php
    ├── ResultSet.php
    ├── Facet.php
    ├── QueryCondition.php
    ├── QueryConditionSet.php
    ├── Client/PDOClient.php
    └── Schema/SchemaColumn.php, Schema/SchemaTable.php
```

## Жёсткие правила

1. **Не добавлять зависимость `avadim/manticore-query-builder-php` или
   `avadim/manticore-query-builder-laravel`.** Query builder живёт в
   `src/QueryBuilder/`, перенесён из MIT-пакета `avadim` с сохранением
   лицензии (`LICENSE-AVADIM-QUERY-BUILDER`, `NOTICE.md`). Не удалять эти
   файлы и не менять копирайты перенесённого кода.

2. **Единственные допустимые runtime-зависимости пакета:**
   `php`, `ext-json`, `ext-mbstring`, `ext-pdo`, `illuminate/contracts`,
   `illuminate/support`, `manticoresoftware/manticoresearch-php`, `psr/log`.
   Всё остальное — только в `require-dev` (orchestra/testbench, phpunit).
   Любое изменение `composer.json` согласовывать с пользователем.

3. **Два разных порта — два разных клиента:**
   - HTTP JSON API (порт 9308): фасад `Manticore`, менеджер `ManticoreManager`,
     внутри только официальный `Manticoresearch\Client`.
   - ManticoreQL/MySQL-протокол (порт 9306): фасад `ManticoreDb`,
     менеджер `QueryBuilderManager`, внутри `Creatik\Manticore\QueryBuilder`.
   - Не смешивать их в одном классе. Конфиг: `connections` (9306) и `http` (9308).

4. **Обратная совместимость с проектом `crm.voltag.ru`:**
   - Фасад `ManticoreDb::table('?catalog')->select(...)->match(...)->exec()`
     должен работать без ручного `init()`. Префикс `?` в имени таблицы
     подставляется из `connections.*.prefix`.
   - Фасад `Manticore` должен повторять API старого
     `App\Services\Manticore\ManticoreManager`: `client()`, `connection(int $timeout)`,
     `table()`, `search()`, `sql()`, `escapeMatch()`. `connection(5)` — таймаут,
     `connection('name')` — именованное HTTP-соединение.
   - Старые плоские ключи конфига `connection` и `mysql-connection` читаются
     как fallback. Секции `catalog_index`, `vector`, `paginate_max_matches`,
     `auto_escape_search_phrase`, `engine` не трогать и не удалять.

5. **Ленивые соединения.** Ни один менеджер не должен открывать соединение
   (PDO/curl) в конструкторе или при resolve из контейнера. `PDOClient`
   подключается только при реальном запросе (`exec`/`query`/`select`/…),
   не при `table()` / `toSql()`. Исключение: `boot()` провайдера вызывает
   только `QueryBuilderManager::configure()` (передача конфига в
   статический `Builder::init`), без подключения.

6. **Совместимость версий:** PHP `^8.1`, Laravel `10.x`–`13.x`. Не использовать
   функции PHP 8.2+/8.3+, если можно обойтись 8.1 (только если реально короче).

## Соглашения по коду

- `declare(strict_types=1);` в начале каждого PHP-файла.
- Namespace корня пакета: `Creatik\Manticore\`. Встроенный builder:
  `Creatik\Manticore\QueryBuilder\...` (пути и имена файлов перенесённых
  классов не менять — это упрощает сравнение с апстримом).
- Докблоки фасадов `@method` держать актуальными при изменении менеджеров.
- Комментарии и документация — на русском (README) / английский допустим
  в PHPDoc для публичного API.
- Минимальные изменения в `src/QueryBuilder/`: сначала адаптация под наш
  namespace/стиль, оптимизации — только отдельными осмысленными правками.

## Тестирование

- Тесты — PHPUnit 11 + orchestra/testbench, каталог `tests/`,
  базовый класс `tests/TestCase.php`.
- Тесты **не должны требовать работающий сервер Manticore**. Проверяем:
  конфиг, резолвинг фасадов/менеджеров, генерацию SQL (`toSql()`),
  разбор конфигурации, ленивость клиента.
- Запуск: `vendor/bin/phpunit`. Перед завершением любой задачи прогонять
  `php -l` по всем файлам `src/` и тесты.

## Проверка в конце задачи

```bash
find src config tests -name '*.php' -print0 | xargs -0 -n1 php -l
composer validate --strict
vendor/bin/phpunit
```

Все три команды должны проходить без ошибок.
