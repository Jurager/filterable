---
title: Sorting
weight: 40
---

## Sort Format

Sorting is controlled by a single `sort` query parameter. Prefix a field name with `-` for descending order:

```
GET /products?sort=price          — ORDER BY price ASC
GET /products?sort=-created_at    — ORDER BY created_at DESC
```

Separate several fields with commas:

```
GET /products?sort=-price,id      — ORDER BY price DESC, id ASC
```

## Declaring Allowed Sort Fields

Declare `$sortable` on the model with the list of fields that may be sorted on:

```php
protected array $sortable = ['id', 'sku', 'price', 'created_at'];
```

A request that attempts to sort by an unlisted field is silently ignored. Only exact matches are checked — there is no wildcard syntax.

## Applying Sort in the Controller

`->sort()` takes the raw `sort` string explicitly — pull it from the request yourself, or pass `null` to skip sorting:

```php
Product::query()->sort($request->query('sort'))->get();
```

A given sort replaces the order the query has, so an order set before `sort()` is the default one. An order added after it breaks ties:

```php
Product::query()->orderBy('name')->sort($sort)->orderBy('id');
```

## Custom Sort Resolvers

For sort fields that require custom SQL — joined columns, expressions, or relations — implement `SortResolver`. Return `true` if the sort was applied, `false` to pass to the next resolver:

```php
use Illuminate\Database\Eloquent\Builder;
use Jurager\Filterable\Contracts\SortResolver;

class PriceWithTaxSortResolver implements SortResolver
{
    public function sort(Builder $query, string $field, string $direction, array $context): bool
    {
        if ($field !== 'price_with_tax') {
            return false;
        }

        $query->orderByRaw('price * 1.2 ' . $direction);

        return true;
    }
}
```

Register it in `$resolvers` on the model — see [Advanced](advanced.md#declaring-resolvers-on-the-model).

Do **not** add the field to `$sortable` — resolvers are called only for fields that are not listed there. The resolver is the declaration. The `$direction` argument is either `'asc'` or `'desc'`.

## Sort Context

An order may depend on more than the model. Pass such values as the second argument of `sort()`, and every sort resolver gets them as `$context`.

An order that spans a relation usually has to agree with how that relation was narrowed. Hand over the `included.` conditions of the filter for that:

```php
use Jurager\Filterable\Filter;

// filter[included.stocks.warehouse_id][in]=1,2&sort=-in_stock
Product::query()
    ->filter($filter)
    ->sort($sort, Filter::parse($filter)->included)
    ->paginate();
```

```php
public function sort(Builder $query, string $field, string $direction, array $context): bool
{
    $warehouseIds = Filter::ids($context, 'stocks.warehouse_id');

    if ($field !== 'in_stock' || $warehouseIds === []) {
        return false;
    }

    // ... order by a correlated subquery over those warehouses

    return true;
}
```

A resolver that misses a value it needs returns `false`: the field stays unresolved and is ignored, like any other unsortable field.
