<?php

declare(strict_types=1);

namespace Jurager\Filterable\Applying;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** Apply the `tree` operator to expand a filter into a nested-set descendant scope. */
class TreeConditionApplier
{
    /** @var array<string, QueryBuilder> Descendant conditions by table and node IDs: each looks its nodes up when built. */
    private array $descendants = [];

    /** Determine whether the value is a tree request and the field permits it. */
    public function isTreeRequest(array $operators, mixed $value): bool
    {
        return is_array($value) && isset($value['tree']) && in_array('tree', $operators, true);
    }

    /** Apply a tree filter directly on the model. */
    public function applyDirect(Builder $query, mixed $value, Model $model): void
    {
        $ids = $this->parseIds($value);

        if (empty($ids) || ! $this->supports($query, $model)) {
            return;
        }

        $this->constrainToDescendants($query, $ids);
    }

    /** Apply a tree filter through a named relation. */
    public function applyThroughRelation(Builder $query, string $relation, mixed $value): void
    {
        $raw = (is_array($value) && isset($value['in'])) ? $value['in'] : $value;
        $ids = $this->parseIds($raw);

        if (empty($ids)) {
            return;
        }

        $query->whereHas($relation, fn (Builder $q) => $this->constrainToDescendants($q, $ids));
    }

    /** Determine whether the model's builder exposes nested-set tree scopes. */
    private function supports(Builder $query, Model $model): bool
    {
        return method_exists($query, 'whereDescendantOrSelf')
            || method_exists($model, 'whereDescendantOrSelf')
            || method_exists($model, 'scopeWhereDescendantOrSelf')
            || Builder::hasGlobalMacro('whereDescendantOrSelf');
    }

    /** Constrain a query to descendants of the given node IDs. */
    private function constrainToDescendants(Builder $query, array $ids): void
    {
        $model = $query->getModel();
        $key   = $model->getTable() . ':' . implode(',', $ids);

        $query->getQuery()->addNestedWhereQuery($this->descendants[$key] ??= $this->descendantsOf($model, $ids));
    }

    /** Build the condition matching descendants of any of the given nodes. */
    private function descendantsOf(Model $model, array $ids): QueryBuilder
    {
        $query = $model->newQueryWithoutScopes();

        foreach ($ids as $id) {
            $query->whereDescendantOrSelf($id, 'or');
        }

        return $query->getQuery();
    }

    /** Parse a value into a list of positive integer IDs. */
    private function parseIds(mixed $value): array
    {
        $ids = [];
        $raw = is_array($value) ? $value : explode(',', (string) $value);

        foreach ($raw as $v) {
            if (! is_scalar($v)) {
                continue;
            }

            $id = (int) $v;

            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
