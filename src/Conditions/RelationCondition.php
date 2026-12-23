<?php

declare(strict_types=1);

namespace Jurager\Filterable\Conditions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** Keeps the records whose relation has a row matching the filter. */
final class RelationCondition
{
    /**
     * @param non-empty-list<string> $path Relation names, with `pivot` in second place for a column of the join table.
     * @param list<string> $operators
     */
    public static function apply(Builder $query, array $path, string $column, array $operators, mixed $value): void
    {
        $isPivotPath = ($path[1] ?? null) === 'pivot';
        $relation    = $isPivotPath || count($path) === 1
            ? Relation::noConstraints(static fn () => $query->getModel()->{$path[0]}())
            : implode('.', $path);

        if ($relation instanceof BelongsToMany && ($isPivotPath || self::isPivotColumn($relation, $column))) {
            self::applyToPivot($query, $relation, $column, $operators, $value);

            return;
        }

        $query->whereHas($relation, static function (Builder $related) use ($column, $operators, $value): void {
            ColumnCondition::apply($related->getQuery(), $related->getModel(), $related->qualifyColumn($column), $operators, $value);
        });
    }

    /** Skip the related table: the join table alone has the answer. */
    private static function applyToPivot(Builder $query, BelongsToMany $relation, string $column, array $operators, mixed $value): void
    {
        $query->whereExists(static function (QueryBuilder $pivot) use ($relation, $column, $operators, $value): void {
            $pivot->selectRaw('1')
                ->from($relation->getTable())
                ->whereColumn($relation->getQualifiedForeignPivotKeyName(), $relation->getQualifiedParentKeyName());

            if ($relation instanceof MorphToMany) {
                $pivot->where($relation->qualifyPivotColumn($relation->getMorphType()), $relation->getMorphClass());
            }

            ColumnCondition::apply($pivot, $relation->newPivot(), $relation->qualifyPivotColumn($column), $operators, $value);
        });
    }

    /** Keys and `withPivot()` columns are read from the join table, except the ID and timestamps, which the related table has too. */
    private static function isPivotColumn(BelongsToMany $relation, string $column): bool
    {
        $related = $relation->getRelated();

        return in_array($column, [$relation->getForeignPivotKeyName(), $relation->getRelatedPivotKeyName()], true)
            || (in_array($column, $relation->getPivotColumns(), true)
                && ! in_array($column, [$related->getKeyName(), $related->getCreatedAtColumn(), $related->getUpdatedAtColumn()], true));
    }
}
