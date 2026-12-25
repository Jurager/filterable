---
title: Filtering
weight: 30
---

## Filter Format

Filters are sent as nested query parameters under the `filter` key. Each entry names a field and may optionally specify an operator:

```
filter[field]=value                    — shorthand for eq
filter[field][operator]=value          — explicit operator
filter[field][in][]=a&filter[field][in][]=b  — list value
```

## Supported Operators

| Alias | Symbolic alias | SQL |
|---|---|---|
| `eq` | `=` | `= value` |
| `ne` | `!=` | `!= value` |
| `gt` | `>` | `> value` |
| `gte` | `>=` | `>= value` |
| `lt` | `<` | `< value` |
| `lte` | `<=` | `<= value` |
| `like` | — | `LIKE '%value%'` (ILIKE with ICU collation on PostgreSQL) |
| `in` | — | `IN (...)` |
| `nin` | — | `NOT IN (...)` |
| `null` | — | `IS NULL` |
| `not_null` | — | `IS NOT NULL` |
| `between` | — | `BETWEEN a AND b` — requires exactly 2 values |
| `not_between` | — | `NOT BETWEEN a AND b` — requires exactly 2 values |
| `tree` | — | Descendant expansion — see [Relations](relations.md#tree-scope) |

Both the short alias (`eq`) and the symbolic alias (`=`) are accepted interchangeably in requests.

## Declaring Allowed Fields

Declare `$filterable` on the model as a field → operator array map:

```php
protected array $filterable = [
    'sku'    => ['eq', 'like'],
    'price'  => ['gte', 'lte', 'between'],
    'status' => ['eq', 'in'],
    'is_active',                 // shorthand — eq only
];
```

A request may only use the operators declared for that field. Any other operator returns HTTP 400.

The primary key needs no declaration: it always accepts `eq`, `in` and `nin`, besides the operators declared for it.

## OR Groups

To apply conditions with OR logic, send filters under `filter[or]`:

```
filter[or][status]=active&filter[or][featured]=1
```

Produces `WHERE (status = 'active' OR featured = 1)`.

To send multiple independent OR groups as a list:

```
filter[or][0][status]=active&filter[or][0][type]=bundle
filter[or][1][status]=sale&filter[or][1][type]=simple
```

Produces `WHERE (status = 'active' AND type = 'bundle') OR (status = 'sale' AND type = 'simple')`.

## AND Groups

`filter[and]` accepts a list of condition groups. Within each group, conditions are OR'd; groups themselves are AND'd:

```
filter[and][0][status]=active&filter[and][0][type]=bundle
filter[and][1][price][gte]=100
```

Produces `WHERE (status = 'active' OR type = 'bundle') AND (price >= 100)`.

## Empty Values

Null and empty-string values are stripped before any filtering logic runs. A request parameter with an empty value is silently dropped:

```
filter[sku]=&filter[status]=active   →  only status filter is applied
```

This also applies inside operator arrays and list values (`in`, `nin`).

## Encoding

Filter keys and string values must be valid UTF-8, including inside operator arrays, lists, and groups. Malformed input returns HTTP 400 before any query is built.

## Time Zones

A date with a time may name its time zone. It is converted to the one of the application, `app.timezone`, before the comparison, so in an application on UTC these requests are the same:

```
filter[created_at][gte]=2026-12-23T17:38:35%2B05:00
filter[created_at][gte]=2026-12-23T12:38:35Z
```

This applies to `created_at`, `updated_at` and the fields with a date cast. A date without a time zone is compared as sent. Write `+` as `%2B`: a plain one in a URL means a space.

## Value Types

Values are not checked against column types before the query runs. When PostgreSQL rejects a value sent in `filter` — a word for a number, an unreadable date, an unknown time zone, a number out of range — the response is HTTP 400 instead of 500. Database errors not caused by a filter value are left as they are. Other databases coerce such values silently.

## Limits

One request may send up to 50 conditions, counting those inside `or` and `and` groups, and one `in`, `nin` or `tree` filter up to 500 values. Exceeding either limit returns HTTP 400.
