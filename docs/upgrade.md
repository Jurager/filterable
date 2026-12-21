---
title: Upgrade guide
weight: 95
---

## Upgrading to 2.0

Requests are read, and answered, as before. These are gone:

| Removed | Instead |
|---|---|
| `$sanitizers` and `Sanitizer` | Clean the input in a form request |
| Subclasses of `Filterable`, `newFilterable()`, `filter{Name}()` methods, `add*Resolver()` | [`$resolvers`](advanced.md#declaring-resolvers-on-the-model) on the model |
| `FilterApplying` and `FilterApplied` events | — |
| `$maxFilters` and `$maxInValues` | The [limits](filtering.md#limits) are fixed |
| `'name' => 'column'` in `$filterable` | Declare the field by its column |
| `FieldResolver::resolve()` and `RelationResolver::resolveRelation()` | [`FilterResolver::filter()`](advanced.md#custom-filter-resolvers) for both; the model is `$query->getModel()` |
| `SortResolver::resolve()` | [`SortResolver::sort()`](sorting.md#custom-sort-resolvers), without the model |
| `FilterParser` and `ParsedFilters` | [`Filter`](advanced.md#reading-a-filter): `parse()`, `ids()`, `map()` for `withSanitized()`, `->conditions` for `->filters`, `->included` for `extractIncluded()` |
| `narrow()`, `filterableResolvers()`, `FilterOperator::isAlias()` and `aliases()` | — |

`tree` now needs [aimeos/laravel-nestedset](https://github.com/aimeos/laravel-nestedset): on any other model it fails instead of being ignored. It also takes 500 nodes at most, as `in` does.

`filter()` and `sort()` change the query at once, like any other call, instead of when it runs:

- Two `filter()` calls both apply. The second one used to replace the first.
- An order added after `sort()` breaks ties. It used to be dropped.
- `with()` after `filter()` replaces the `included.*` conditions on the same relation, so put it before. An `orWhere()` after `filter()` is an alternative to the filter, as it is to any other condition.
- `sort()` does not see the filter: [pass the `included.*` conditions](sorting.md#sort-context) to it when a sort resolver needs them.

A column of `withPivot()` is read from the join table without looking into the schema. If the related table has a column of that name too, the join table now wins, except for the ID and timestamps.

`filterableFields()` and `sortableFields()` return the fields by name: a field listed without operators comes as `['eq']`, a sort as `'name' => 'column'`.

## Upgrading to 1.9.11

The package reads the `filter`, `sort` and `page` parameters and nothing else.

| Before | After |
|---|---|
| `cached()`, the `$cache` property, `config/filterable.php`, `FILTERABLE_CACHE_TTL` | [Laravel's cache](https://laravel.com/docs/cache): `Cache::remember()` and `Cache::forget()` where the data changes |
| `resolveRouteBinding()` of `HasFilterable`, which looked a model up by an attribute of `jurager/eav` | A `resolveRouteBinding()` of your own that calls `whereAttribute()` |

Saving a model no longer flushes a cache tag. Remove `filterableCacheConfig()` from your models as well.
