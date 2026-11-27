# Changelog

All notable changes to `drashupkin/laravel-manticore` are documented in this file.

## Unreleased

- Laravel `Model` + `Query` over the official HTTP client (`manticoresoftware/manticoresearch-php`).
- `get()` / `first()` / `pluck()` return `Illuminate\Support\Collection` (or models).
- `Manticore::query()` and `ManticoreDb::table()` share the same HTTP Query layer.
- `?table` prefix resolution via `http.connections.*.prefix`.
- `toSearchBody()` for offline debugging/tests.
- Treat `src/QueryBuilder/` as legacy source (rewritable), not the public API.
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
