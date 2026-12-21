---
title: Filterable
weight: 1
---

## Introduction

The package converts HTTP filter query parameters into Eloquent query constraints with minimal setup. Define the allowed fields and operators, add the `HasFilterable` trait to your model, and call `->filter()` on the query builder.

The package takes care of parsing, operator resolution, and relation queries.
The filter format follows the JSON:API convention:

```
GET /products?filter[sku][like]=shirt&filter[status]=active&sort=-created_at
```

Filtering is strictly allow-listed: only fields defined in $filterable can be applied. Unknown fields are delegated to registered resolvers and are ignored when no resolver can handle them.

## Requirements

- PHP 8.4 or higher
- Laravel 11, 12, or 13

## Documentation

- [Installation](installation.md) — Composer setup, service provider
- [Quickstart](quickstart.md) — attach the trait, declare the fields, call filter()
- [Filtering](filtering.md) — operators, OR / AND groups, limits
- [Sorting](sorting.md) — sort string format, aliases, default sort, custom resolvers
- [Pagination](pagination.md) — `page[number]` parameter and links
- [Relations](relations.md) — dot notation, bracket format, pivot columns, tree scope, included eager loads
- [Advanced](advanced.md) — custom resolvers, bound models
- [Upgrade guide](upgrade.md)
