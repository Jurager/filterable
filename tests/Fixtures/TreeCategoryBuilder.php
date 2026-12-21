<?php

declare(strict_types=1);

namespace Jurager\Filterable\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;

/**
 * Minimal stand-in for a nested-set query builder such as aimeos/laravel-nestedset's
 * `Aimeos\Nestedset\QueryBuilder`, which exposes `whereDescendantOrSelf` on the query
 * builder rather than on the model. Not a real nested-set implementation — just enough
 * to prove TreeConditionApplier detects and calls through to it.
 */
class TreeCategoryBuilder extends Builder
{
    /** Nodes asked for: a real nested-set builder reads each of them from the database. */
    public static int $lookups = 0;

    public function whereDescendantOrSelf(int|string $id, string $boolean = 'and'): static
    {
        self::$lookups++;

        return $this->where('id', '=', $id, $boolean);
    }
}
