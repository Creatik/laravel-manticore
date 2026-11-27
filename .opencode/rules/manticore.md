# Правила проекта drashupkin/laravel-manticore

Цель: лучшая Laravel-обёртка над Manticore Search на официальном клиенте
[`manticoresoftware/manticoresearch-php`](https://github.com/manticoresoftware/manticoresearch-php)
и [manual.manticoresearch.com](https://manual.manticoresearch.com/).

## Публичный API (основной)

```text
src/
├── Model.php                      # Eloquent-like документ
├── Query.php                      # Laravel Builder → HTTP Search → Collection
├── Support/TableName.php          # префикс ?table
├── ManticoreManager.php           # фасад Manticore (client + query)
├── QueryBuilderManager.php        # фасад ManticoreDb → тот же Query
├── ManticoreServiceProvider.php
└── Facades/Manticore.php, ManticoreDb.php
```

`src/QueryBuilder/` — устаревший исходник (avadim MIT). Можно переписывать и
удалять по мере замены. Не тащить его API наружу. Пока файлы derived — сохранять
`LICENSE-AVADIM-QUERY-BUILDER` / `NOTICE.md`.

## Жёсткие правила

1. **Движок поиска — официальный HTTP-клиент** (`Manticoresearch\Client` /
   `Search` / `Table`), порт 9308. Документация поведения — manual.manticoresearch.com
   (MATCH / filters / sort / limit / aggs).

2. **Laravel-синтаксис снаружи:** `Model` + `Query`, результаты — `Illuminate\Support\Collection`.
   `match()` по умолчанию = `query_string`. `where*` → `filter`. `orderBy` → `sort`.
   `get()` / `first()` / `pluck()` — Collection / модель.

3. **Не добавлять** composer-зависимости `avadim/*`. Runtime deps только:
   `php`, `ext-json`, `ext-mbstring`, `ext-pdo`, `illuminate/contracts`,
   `illuminate/support`, `manticoresoftware/manticoresearch-php`, `psr/log`.
   Изменения `composer.json` согласовывать с пользователем.

4. **BC crm.voltag.ru:**
   - `ManticoreDb::table('?catalog')->select(...)->match(...)->where(...)->get()`
   - префикс `?` из `http.connections.*.prefix` (fallback `connections.*.prefix`)
   - `Manticore`: `client()`, `connection(5|'name')`, `table()`, `search()`, `sql()`,
     `escapeMatch()`, плюс `query($table)`
   - flat `connection` fallback; app-секции (`catalog_index`, `vector`, …) не удалять

5. **Ленивость:** менеджеры не открывают сеть в конструкторе. HTTP уходит только
   на `get()` / `exec()` / `sql()` / raw client calls. `toSearchBody()` — без сети.

6. **Версии:** PHP `^8.1` (включая 8.5), Laravel `10.x`–`13.x`.

## Соглашения

- Namespace: `Creatik\Manticore\`
- `declare(strict_types=1);` в каждом PHP-файле
- README на русском; PHPDoc публичного API — EN ок
- Тесты без живого Manticore: body через `toSearchBody()`, hydrate Model из ResultHit

## Проверка в конце задачи

```bash
find src config tests -name '*.php' -print0 | xargs -0 -n1 php -l
composer validate --strict
vendor/bin/phpunit
```
