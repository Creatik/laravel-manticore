# Changelog

All notable changes to `creatik/laravel-manticore` are documented in this file.

## Unreleased

- Composer package name is `creatik/laravel-manticore`, matching the `Creatik\Manticore` namespace.
- Laravel `Model` + `Query` over the official HTTP client (`manticoresoftware/manticoresearch-php`).
- `get()` / `first()` / `pluck()` return `Illuminate\Support\Collection` (or models).
- `Manticore::query()` and `ManticoreDb::table()` share the same HTTP Query layer.
- `?table` prefix resolution via `http.connections.*.prefix`.
- `toSearchBody()` for offline debugging/tests.
- Document writes mapped to the official OpenAPI: insert, replace, update, delete, bulk, autocomplete.
- `Functions\Math` and `Query::expression()` for Manticore mathematical functions.
- `Functions\Rank` and `Query::ranker()` for searching and ranking functions.
- `Functions\Strings`, `Functions\Geo`, and `Functions\Misc` for string, geo, and other expressions.
- `Query::optimize()` compacts an RT table via `OPTIMIZE TABLE` (`cutoff`, `sync`).
- Mixed `Query::bulk()`, partial `updatePartial()`, `percolate()`, and `Manticore::token()`.
- Search: `knn()`, `join()`, `groupBy()`, `scroll()`, `whereNull()`, `whereNotIn()`, `whereNotBetween()`, `paginate()`.
- Model instance `save()` / `delete()` and `$casts`.
- Reference SQL builders: schema, truncate, flush, show, explain, suggest, keywords, snippets.
- Expression helpers for type casts, arrays, date/time, polygons, `GROUP_CONCAT()`, and `HIGHLIGHT()`.
- Vector search: text and document KNN, HNSW options, `float_vector` columns, rebuild, hybrid fusion, and conversational chat.
- Remove the avadim-derived `src/QueryBuilder/` and its extra license file. The public API is the HTTP client.
- Rename package namespace to `Creatik\Manticore`.
- GitHub Actions PHPUnit matrix (PHP 8.1–8.5 × Laravel 10–13).

## 1.0.0 - 2026-11-27

- Initial release.
- Laravel service provider with auto-discovery.
- HTTP client wrapper for `manticoresoftware/manticoresearch-php` (facade `Manticore`).
- Built-in query builder (facade `ManticoreDb`) ported from
  `avadim/manticore-query-builder-php` into `src/QueryBuilder/`.
- Named HTTP connections and per-call timeout overrides.
- Publishable configuration.
