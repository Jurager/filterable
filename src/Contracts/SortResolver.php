<?php

declare(strict_types=1);

namespace Jurager\Filterable\Contracts;

use Illuminate\Database\Eloquent\Builder;

/** Handles the sort fields a model does not declare. */
interface SortResolver
{
    /**
     * Order the query by the field, returning whether the field is this resolver's.
     *
     * @param 'asc'|'desc' $direction
     * @param array<string, mixed> $context Values passed to `sort()`, for an order that depends on more than the model.
     */
    public function sort(Builder $query, string $field, string $direction, array $context): bool;
}
