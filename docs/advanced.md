---
title: Advanced
weight: 80
---

## Declaring Resolvers on the Model

For a resolver or two, list them in `$resolvers` alongside `$filterable` and `$sortable`. Class strings are resolved through the container, instances are used as-is, and each is wired up by type — `FilterResolver`, `SortResolver`, or both:

```php
class Product extends Model
{
    use HasFilterable;

    protected array $sortable  = ['id', 'price'];
    protected array $resolvers = [StockSortResolver::class];
}
```

This is scoped to the model. Resolvers that should apply to *every* model belong in the container instead, tagged with `FilterableServiceProvider::RESOLVER_TAG`; both sources are merged. Resolvers are built only when a request names a field the model does not declare.

## Custom Filter Resolvers

A filter resolver handles the fields that are **not declared in `$filterable`**. Implement `FilterResolver` — return `true` if the filter was handled, `false` to pass to the next resolver:

```php
use Illuminate\Database\Eloquent\Builder;
use Jurager\Filterable\Contracts\FilterResolver;

class PriceRangeResolver implements FilterResolver
{
    public function filter(Builder $query, string $field, mixed $value): bool
    {
        if ($field !== 'price_range') {
            return false;
        }

        [$min, $max] = explode(',', (string) $value, 2);
        $query->whereBetween('price', [(float) $min, (float) $max]);

        return true;
    }
}
```

A dotted field such as `tags.active` reaches the resolvers only when `$filterable` declares some other field of that relation, since a resolver may call the relation by name:

```php
public function filter(Builder $query, string $field, mixed $value): bool
{
    if ($field !== 'tags.active') {
        return false;
    }

    $query->whereHas('tags', fn (Builder $tags) => $tags->where('active', (bool) $value));

    return true;
}
```

Sort fields have [resolvers](sorting.md#custom-sort-resolvers) of their own.

## Reading a Filter

`Filter::parse()` gives the conditions the package sees in a request, for code that uses them outside of a query, such as a search engine:

```php
use Jurager\Filterable\Filter;

$filter = Filter::parse($request->query('filter', []));

$filter->conditions; // ['status' => 'active', 'price' => ['gte' => '100']]
$filter->orGroups;
$filter->andGroups;
$filter->included;   // without the prefix

Filter::ids($filter->conditions, 'category_id'); // [1, 2] of `1,2`, a list, `in` or `eq`
```

`map()` returns a copy with a callback applied to the conditions and to every group.

## Models Bound to a Route

`filter[included.*]` eager-loading (see [Filtered Eager-Loading](relations.md#filtered-eager-loading-included)) is applied by `filter()`, so a bound model comes without it. Load the scoped relations with `loadIncludedRelations()`:

```php
// Route definition
Route::get('/products/{product}', [ProductController::class, 'show']);

// Request — loads prices restricted to price_type_id = 1
GET /products/42?filter[included.prices.price_type_id][in]=1
```

```php
public function show(Request $request, Product $product): JsonResponse
{
    $product->loadIncludedRelations($request->query('filter', []));

    return response()->json($product);
}
```

Relations the model has already loaded are left as they are. For a collection fetched without `filter()`, such as search engine hits, `Product::loadIncludedRelationsForMany($products, $filter)` does the same with one query per relation for the whole collection.
