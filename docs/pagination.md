---
title: Pagination
weight: 45
---

Laravel reads the page of a list from `page`. Add `JsonApiPagination` to the routes that take it from the JSON:API `page[number]` parameter instead:

```php
use Illuminate\Support\Facades\Route;
use Jurager\Filterable\Http\Middleware\JsonApiPagination;

Route::middleware(JsonApiPagination::class)->get('/products', [ProductController::class, 'index']);
```

Paginate as usual: `paginate()` and `simplePaginate()` return the requested page, and an invalid number leads to the first one.

```
GET /products?filter[status]=active&sort=-created_at&page[number]=2&page[size]=20
```

The middleware does not read `page[size]`, pass it yourself:

```php
return ProductResource::collection(
    Product::query()
        ->filter($request->query('filter', []))
        ->sort($request->query('sort'))
        ->paginate($request->integer('page.size', 15)),
);
```

## Skip the count

`paginate()` runs a second query to count the matches. `page()` returns the same paginator and runs it only when the page is full: the number of rows on the last page already gives the total. The package adds it to every Eloquent query.

```php
Product::query()->filter($filter)->sort($sort)->page(100);
```

It never runs more queries than `paginate()`. Keep `paginate()` for a many-to-many relation: only the relation itself loads the pivot.

## Links

The links of a resource collection carry `page[number]` and keep the rest of the request query, so every page continues the same result. `meta` has the total only:

```json
{
    "data": [],
    "links": {
        "first": "https://example.com/products?filter[status]=active&sort=-created_at&page[number]=1&page[size]=20",
        "last": "https://example.com/products?filter[status]=active&sort=-created_at&page[number]=5&page[size]=20",
        "prev": "https://example.com/products?filter[status]=active&sort=-created_at&page[number]=1&page[size]=20",
        "next": "https://example.com/products?filter[status]=active&sort=-created_at&page[number]=3&page[size]=20"
    },
    "meta": {
        "total": 100
    }
}
```

Routes without the middleware keep Laravel's pagination.
