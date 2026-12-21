<?php

declare(strict_types=1);

namespace Jurager\Filterable\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Jurager\Filterable\Filterable;
use Jurager\Filterable\FilterableFactory;
use Jurager\Filterable\Scopes\PendingFilterScope;
use Jurager\Filterable\Scopes\PendingSortScope;
use Jurager\Filterable\Support\ParsedFilters;

/** Provide filtering and sorting capabilities to Eloquent models. */
trait HasFilterable
{
    /** Global scope key under which the pending filter scope is registered. */
    public const string FILTER_SCOPE = '_filterable_filter';

    /** Global scope key under which the pending sort scope is registered. */
    public const string SORT_SCOPE = '_filterable_sort';

    /** Cached Filterable definition instance. */
    private ?Filterable $filterableInstance = null;

    /** @var array<string, mixed> Constraints awaiting the next sort() call on this model instance. */
    private array $pendingSortContext = [];

    /**
     * Get the fields the model allows filtering on, mapped to their permitted operators.
     *
     * @return array<string, array<string>|string>
     */
    public function filterableFields(): array
    {
        return $this->filterablePropertyArray('filterable');
    }

    /**
     * Get the fields the model allows sorting on.
     *
     * @return array<int, string>
     */
    public function sortableFields(): array
    {
        return $this->filterablePropertyArray('sortable');
    }

    /** Get the resolvers declared on the model, as class strings or instances. */
    public function filterableResolvers(): array
    {
        return $this->filterablePropertyArray('resolvers');
    }

    /** Read an array property from the model if defined. */
    private function filterablePropertyArray(string $name): array
    {
        return property_exists($this, $name) && is_array($this->{$name}) ? $this->{$name} : [];
    }

    /** Build or retrieve the cached Filterable definition. */
    protected function newFilterable(): Filterable
    {
        return $this->filterableInstance ??= (new FilterableFactory())->make(
            $this->filterablePropertyArray('filterable'),
            $this->filterablePropertyArray('sortable'),
            $this->filterablePropertyArray('sanitizers'),
            $this->filterablePropertyArray('resolvers'),
        );
    }

    /**
     * Apply filter conditions to the query.
     */
    public function scopeFilter(Builder $query, array $filter): Builder
    {
        if (empty($filter)) {
            return $query;
        }

        $this->pendingSortContext = ParsedFilters::extractIncluded($filter);

        $query->withGlobalScope(self::FILTER_SCOPE, new PendingFilterScope($this->newFilterable(), $filter));

        return $query;
    }

    /**
     * Apply a sort specification to the query.
     *
     * @param array<string, mixed> $context Request-scoped values forwarded to the sort resolvers, for orderings that depend on data outside the model.
     */
    public function scopeSort(Builder $query, ?string $sort, array $context = []): Builder
    {
        $pending = $this->pendingSortContext;

        $this->pendingSortContext = [];

        $query->withGlobalScope(self::SORT_SCOPE, new PendingSortScope($this->newFilterable(), $sort, [...$pending, ...$context]));

        return $query;
    }

    /**
     * Get the current page of the query, counting the matches only when the page does not show how many there are.
     */
    public function scopePage(Builder $query, int $perPage): LengthAwarePaginator
    {
        $page  = Paginator::resolveCurrentPage();
        $items = $query->forPage($page, $perPage)->get();

        // A page that is not full is the last one.
        $isLast = $items->count() < $perPage && ($page === 1 || $items->isNotEmpty());
        $total  = $isLast ? ($page - 1) * $perPage + $items->count() : $query->toBase()->getCountForPagination();

        return new LengthAwarePaginator($items, $total, $perPage, $page, ['path' => Paginator::resolveCurrentPath()]);
    }

    /** Narrow a list of primary keys down to those matching filter conditions. */
    public function narrow(array $ids, array $filter): array
    {
        $keyName = $this->getKeyName();

        return $this->newQuery()
            ->whereIn($this->qualifyColumn($keyName), $ids)
            ->filter($filter)
            ->pluck($keyName)
            ->all();
    }

    /** Eager-load relations scoped by included conditions. */
    public function loadIncludedRelations(array $filter): static
    {
        $included = ParsedFilters::extractIncluded($filter);

        if (empty($included)) {
            return $this;
        }

        foreach ($this->newFilterable()->filterableRelations($included, $this) as $relation => $callback) {

            if ($this->relationLoaded($relation)) {
                continue;
            }

            /** @var Relation $query */
            $query = $this->{$relation}();

            $callback($query);

            $this->setRelation($relation, $query->getResults());
        }

        return $this;
    }

    /** Eager-load relations scoped by included conditions, batched for a whole collection. */
    public static function loadIncludedRelationsForMany($models, array $filter): void
    {
        if ($models->isEmpty()) {
            return;
        }

        $included = ParsedFilters::extractIncluded($filter);

        if (empty($included)) {
            return;
        }

        $template = $models->first();

        foreach ($template->newFilterable()->filterableRelations($included, $template) as $relation => $callback) {
            if ($template->relationLoaded($relation)) {
                continue;
            }

            $models->loadMissing([$relation => $callback]);
        }
    }

    /**
     * Determine whether this model instance satisfies the given filter conditions.
     */
    public function matchesFilter(array $filter): bool
    {
        return $this->newQuery()->whereKey($this->getKey())->filter($filter)->exists();
    }
}
