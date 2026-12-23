<?php

declare(strict_types=1);

namespace Jurager\Filterable;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Jurager\Filterable\Conditions\ColumnCondition;
use Jurager\Filterable\Conditions\RelationCondition;
use Jurager\Filterable\Conditions\TreeCondition;
use Jurager\Filterable\Contracts\FilterResolver;
use Jurager\Filterable\Contracts\SortResolver;
use Jurager\Filterable\Exceptions\TooManyFiltersException;

/** What a model lets a request filter and sort by, and the query conditions made of it. */
final class Filterable
{
    /** The most conditions one request may send. */
    private const int MAX_FILTERS = 50;

    private readonly TreeCondition $tree;

    /**
     * @param array<string, list<string>|string> $fields Operators by field, or `boolean`.
     * @param array<string, string> $sorts Columns by the name a request sorts by.
     * @param array<object|class-string> $resolvers Resolvers of the model, asked after those tagged in the container.
     */
    public function __construct(
        private readonly array $fields = [],
        private readonly array $sorts = [],
        private readonly array $resolvers = [],
    ) {
        $this->tree = new TreeCondition();
    }

    /** Constrain the query and the relations it loads by the conditions of a filter. */
    public function filter(Builder $query, Filter $filter): void
    {
        $total = count($filter->conditions) + array_sum(array_map(count(...), [...$filter->orGroups, ...$filter->andGroups]));

        if ($total > self::MAX_FILTERS) {
            throw new TooManyFiltersException($total, self::MAX_FILTERS);
        }

        $this->applyAll($query, $filter->conditions);

        if ($filter->orGroups !== []) {
            $query->where(function (Builder $any) use ($filter): void {
                foreach ($filter->orGroups as $group) {
                    $any->orWhere(fn (Builder $all) => $this->applyAll($all, $group));
                }
            });
        }

        foreach ($filter->andGroups as $group) {
            $query->where(function (Builder $any) use ($group): void {
                foreach ($group as $field => $value) {
                    $any->orWhere(fn (Builder $one) => $this->apply($one, (string) $field, $value));
                }
            });
        }

        $query->with($this->included($query->getModel(), $filter->included));
    }

    /**
     * Order the query by a JSON:API sort string, replacing any order it has.
     *
     * @param array<string, mixed> $context Passed on to the sort resolvers.
     */
    public function sort(Builder $query, string $sort, array $context = []): void
    {
        $query->reorder();

        foreach (explode(',', $sort) as $segment) {
            $segment   = trim($segment);
            $field     = str_starts_with($segment, '-') ? substr($segment, 1) : $segment;
            $direction = $field === $segment ? 'asc' : 'desc';

            if (isset($this->sorts[$field])) {
                $query->orderBy($this->sorts[$field], $direction);
            } elseif (preg_match('/^\w+(\.\w+)*$/', $field)) {
                foreach ($this->resolvers(SortResolver::class) as $resolver) {
                    if ($resolver->sort($query, $field, $direction, $context)) {
                        break;
                    }
                }
            }
        }
    }

    /**
     * Get the constraints of the declared relations that `included.*` conditions scope.
     *
     * @param array<string, mixed> $included
     * @return array<string, callable>
     */
    public function included(Model $model, array $included): array
    {
        $filters = [];

        foreach (array_intersect_key($included, $this->fields) as $path => $value) {
            if (str_contains($path, '.')) {
                [$relation, $field] = explode('.', $path, 2);

                $filters[$relation][$field] = $value;
            }
        }

        $constraints = [];

        foreach ($filters as $relation => $filter) {
            if ($model->isRelation($relation) && method_exists($model->{$relation}()->getRelated(), 'scopeFilter')) {
                $constraints[$relation] = static fn ($query) => $query->filter($filter);
            }
        }

        return $constraints;
    }

    /** @param array<array-key, mixed> $conditions */
    private function applyAll(Builder $query, array $conditions): void
    {
        foreach ($conditions as $field => $value) {
            $this->apply($query, (string) $field, $value);
        }
    }

    private function apply(Builder $query, string $field, mixed $value): void
    {
        $config = $this->fields[$field] ?? null;

        if ($config === null) {
            $this->delegate($query, $field, $value);

            return;
        }

        $operators = is_array($config) ? $config : ['eq'];
        $isTree    = is_array($value) && isset($value['tree']) && in_array('tree', $operators, true);

        if (str_contains($field, '.')) {
            $path   = explode('.', $field);
            $column = array_pop($path);

            $isTree
                ? $this->tree->applyThrough($query, implode('.', $path), $value['tree'])
                : RelationCondition::apply($query, $path, $column, $operators, $value);
        } elseif ($config === 'boolean' || $query->getModel()->hasCast($field, ['bool', 'boolean'])) {
            ColumnCondition::boolean($query->getQuery(), $field, $value);
        } elseif ($isTree) {
            $this->tree->apply($query, $value['tree']);
        } else {
            ColumnCondition::apply($query->getQuery(), $query->getModel(), $field, $operators, $value);
        }
    }

    /** Offer an undeclared field to the resolvers until one takes it. */
    private function delegate(Builder $query, string $field, mixed $value): void
    {
        $relation = strstr($field, '.', true);

        // Resolvers call the relation by this name, so only a relation with a declared field may reach them.
        if ($relation !== false && ! array_any($this->fields, static fn (mixed $_, string $declared): bool => str_starts_with($declared, "{$relation}."))) {
            return;
        }

        foreach ($this->resolvers(FilterResolver::class) as $resolver) {
            if ($resolver->filter($query, $field, $value)) {
                return;
            }
        }
    }

    /**
     * Get the resolvers of one kind, each built only when its turn comes.
     *
     * @template T of object
     * @param class-string<T> $contract
     * @return iterable<T>
     */
    private function resolvers(string $contract): iterable
    {
        foreach ([...app()->tagged(FilterableServiceProvider::RESOLVER_TAG), ...$this->resolvers] as $resolver) {
            if (is_a($resolver, $contract, true)) {
                yield is_string($resolver) ? app($resolver) : $resolver;
            }
        }
    }
}
