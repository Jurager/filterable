<?php

declare(strict_types=1);

namespace Jurager\Filterable\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Jurager\Filterable\Contracts\FilterResolver;
use Jurager\Filterable\Contracts\SortResolver;

/** Implements both contracts to prove one declared resolver can serve filtering and sorting. */
class CheapResolver implements FilterResolver, SortResolver
{
    public function filter(Builder $query, string $field, mixed $value): bool
    {
        if ($field !== 'cheap') {
            return false;
        }

        $query->where('price', '<', (float) $value);

        return true;
    }

    public function sort(Builder $query, string $field, string $direction, array $context): bool
    {
        if ($field !== 'cheapness') {
            return false;
        }

        $query->orderBy('price', $direction);

        return true;
    }
}
