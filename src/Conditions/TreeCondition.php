<?php

declare(strict_types=1);

namespace Jurager\Filterable\Conditions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** Widens the given nodes of a nested set to their descendants. */
final class TreeCondition
{
    /** @var array<string, list<array{int, int}>> Bounds of the nodes by table and IDs. */
    private array $bounds = [];

    /** Keep the given nodes and their descendants. */
    public function apply(Builder $query, mixed $value): void
    {
        $this->constrain($query, self::ids($value));
    }

    /** Keep the records whose relation leads to the given nodes or their descendants. */
    public function applyThrough(Builder $query, string $relation, mixed $value): void
    {
        $ids = self::ids($value);

        if ($ids !== []) {
            $query->whereHas($relation, fn (Builder $related) => $this->constrain($related, $ids));
        }
    }

    /** @param list<int> $ids */
    private function constrain(Builder $query, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $model  = $query->getModel();
        $column = $model->qualifyColumn($model->getLftName());
        $bounds = $this->bounds[$model->getTable() . ':' . implode(',', $ids)] ??= self::lookUp($model, $ids);

        $query->getQuery()->where(static function (QueryBuilder $any) use ($column, $bounds): void {
            foreach ($bounds as $range) {
                $any->orWhereBetween($column, $range);
            }
        });
    }

    /**
     * @param list<int> $ids
     * @return list<array{int, int}>
     */
    private static function lookUp(Model $model, array $ids): array
    {
        [$left, $right] = [$model->getLftName(), $model->getRgtName()];

        $nodes = $model->newNestedSetQuery()->toBase()->whereIn($model->getKeyName(), $ids)->orderBy($left)->get([$left, $right]);

        if ($nodes->count() !== count($ids)) {
            throw new ModelNotFoundException();
        }

        return $nodes->map(static fn (object $node): array => [$node->{$left}, $node->{$right}])->all();
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        $ids = array_map(intval(...), array_filter(ColumnCondition::values($value['in'] ?? $value), is_scalar(...)));

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }
}
