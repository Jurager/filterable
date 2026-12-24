---
title: Relations
weight: 50
---

## Filtering Relation Columns

Use dot notation to filter on a column in a related table. The package automatically builds the appropriate `whereHas` subquery:

```
GET /products?filter[category.name][like]=phones
```

```sql
WHERE EXISTS (
  SELECT 1 FROM categories
  WHERE categories.id = products.category_id
    AND categories.name LIKE '%phones%'
)
```

Declare the relation path in `$filterable` the same way as a regular field:

```php
protected array $filterable = [
    'category.name' => ['eq', 'like'],
    'tags.slug'     => ['in'],
];
```

## Bracket Format

Some HTTP clients cannot send dots in parameter names. The bracket format is equivalent:

```
filter[category][name][like]=phones
```

The parser flattens bracket notation to dot notation before any processing, so `filter[category][name]` and `filter[category.name]` are interchangeable. This works at any depth, inside `or` / `and` groups, and for the [`included.` prefix](#filtered-eager-loading-included):

```
filter[tags][pivot][weight][gte]=5              →  filter[tags.pivot.weight][gte]=5
filter[included][prices][price_type_id][in]=1   →  filter[included.prices.price_type_id][in]=1
```

A bracket segment named after an [operator](filtering.md#supported-operators) is read as that operator, so use the dot form for a relation or column with such a name. When a request names the same path in both forms, the one that comes later replaces the earlier one.

A condition that mixes operators with nested fields returns HTTP 400, because neither reading of it is certain:

```
filter[category][in]=1&filter[category][name]=phones      →  400
filter[category][in]=1&filter[category.name]=phones       →  both conditions apply
```

## Pivot Columns

For many-to-many relations, filter on pivot table columns by including `pivot` in the path:

```
GET /products?filter[tags.pivot.weight][gte]=5
```

```php
protected array $filterable = [
    'tags.pivot.weight' => ['gte', 'lte'],
];
```

The package detects the `pivot` segment and issues a `wherePivot` condition on the join table.

The segment can be left out for the keys of the join table and for the columns that the relation declares with `withPivot()`: `'tags.weight'` filters the join table too. The ID and the timestamps are always those of the related table.

## Tree Scope

For models of [aimeos/laravel-nestedset](https://github.com/aimeos/laravel-nestedset), the `tree` operator keeps the given nodes with all their descendants:

```
GET /categories?filter[id][tree]=5
GET /products?filter[categories.id][tree]=5,8
```

List `tree` among the operators of the node's key, on the model itself or through a relation:

```php
protected array $filterable = [
    'categories.id' => ['eq', 'tree'],
];
```

An ID with no node is answered with HTTP 404.

## Filtered Eager-Loading (`included.*`)

Use the `included.` prefix to eager-load a relation with a filter scoped to that relation. This is distinct from `whereHas` filtering: the main query is not constrained, but each loaded record has a pre-filtered subset of the relation.

Declare the relation field in `$filterable` as usual:

```php
protected array $filterable = [
    'prices.price_type_id' => ['eq', 'in'],
];
```

Request:

```
GET /products?filter[included.prices.price_type_id][in]=1
```

This returns **all products**, with each product's `prices` relation eager-loaded and restricted to entries where `price_type_id IN (1)`.

Compare with `filter[prices.price_type_id][in]=1` (no `included.` prefix), which filters the products themselves using a `whereHas` subquery.

**Requirements:**

- `prices.price_type_id` must be declared in the model's `$filterable`
- The related model returned by `prices()` must use `HasFilterable`
- `price_type_id` must be declared in the related model's `$filterable`

For simple eager-loading without a filter constraint, use [`with()`](https://laravel.com/docs/eloquent-relationships#eager-loading) directly in the controller or apply a [custom filter resolver](advanced.md#custom-filter-resolvers). Put `with()` before `filter()`: loading the same relation after it drops the conditions.
