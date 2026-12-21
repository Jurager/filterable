<?php

declare(strict_types=1);

namespace Jurager\Filterable\Contracts;

use Illuminate\Database\Eloquent\Builder;

/** Handles the filter fields a model does not declare. */
interface FilterResolver
{
    /**
     * Constrain the query by the field, returning whether the field is this resolver's.
     *
     * @param string $field A dotted field always starts with a relation the model declares a field of.
     */
    public function filter(Builder $query, string $field, mixed $value): bool;
}
