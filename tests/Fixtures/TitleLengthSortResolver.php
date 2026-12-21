<?php

declare(strict_types=1);

namespace Jurager\Filterable\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Jurager\Filterable\Contracts\SortResolver;

class TitleLengthSortResolver implements SortResolver
{
    public function sort(Builder $query, string $field, string $direction, array $context): bool
    {
        if ($field !== 'title_length') {
            return false;
        }

        $query->orderByRaw('length(title) ' . $direction);

        return true;
    }
}
