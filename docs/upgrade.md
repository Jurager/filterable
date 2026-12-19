---
title: Upgrade guide
weight: 95
---

## Upgrading to 1.9.11

The package reads the `filter`, `sort` and `page` parameters and nothing else.

| Before | After |
|---|---|
| `cached()`, the `$cache` property, `config/filterable.php`, `FILTERABLE_CACHE_TTL` | [Laravel's cache](https://laravel.com/docs/cache): `Cache::remember()` and `Cache::forget()` where the data changes |
| `resolveRouteBinding()` of `HasFilterable`, which looked a model up by an attribute of `jurager/eav` | A `resolveRouteBinding()` of your own that calls `whereAttribute()` |

Saving a model no longer flushes a cache tag. Remove `filterableCacheConfig()` from your models as well.
