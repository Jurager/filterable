---
title: Quickstart
weight: 20
---

## Setup

Add `HasFilterable` to the model and declare which fields and operators are allowed:

```php
use Jurager\Filterable\Concerns\HasFilterable;

class Product extends Model
{
    use HasFilterable;

    protected array $filterable = [
        'sku'        => ['eq', 'like'],
        'status'     => ['eq', 'in'],
        'price'      => ['eq', 'gt', 'gte', 'lt', 'lte', 'between'],
        'created_at' => ['gte', 'lte'],
        'is_active',               // shorthand — only eq allowed
    ];

    protected array $sortable = ['id', 'sku', 'price', 'created_at'];
}
```

Fields listed without an operator array (`'is_active'`) default to `['eq']`.

## Applying Filters in a Controller

```php
public function index(Request $request): JsonResponse
{
    $products = Product::query()
        ->filter($request->query('filter', []))
        ->sort($request->query('sort'))
        ->paginate();

    return response()->json($products);
}
```

`->filter()` takes the raw `filter[]` array and `->sort()` takes the raw `sort` string — both explicitly, there is no implicit request reading. Pull them from the current request yourself, or pass a literal array:

```php
Product::query()->filter(['sku' => ['like' => 'shirt']])->paginate();
```

## Example Request

```
GET /products?filter[sku][like]=shirt&filter[status]=active&filter[price][gte]=100&sort=-created_at
```

```sql
SELECT * FROM products
WHERE sku LIKE '%shirt%'
  AND status = 'active'
  AND price >= 100
ORDER BY created_at DESC
```

For conditions and orderings the declaration cannot express, see [Advanced](advanced.md).
