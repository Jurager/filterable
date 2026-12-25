<?php

declare(strict_types=1);

namespace Jurager\Filterable\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Jurager\Filterable\Filter;
use Jurager\Filterable\Filterable;

/** Lets requests filter and sort the queries of a model. */
trait HasFilterable
{
    /**
     * Get the operators of every field a request may filter by, or `boolean`; the key is always one of them.
     *
     * @return array<string, list<string>|string>
     */
    public function filterableFields(): array
    {
        $fields = [];

        foreach ($this->filterableProperty('filterable') as $field => $operators) {
            is_int($field) ? $fields[$operators] = ['eq'] : $fields[$field] = $operators;
        }

        $key = $this->getKeyName();

        $fields[$key] = array_values(array_unique([...(array) ($fields[$key] ?? []), 'eq', 'in', 'nin']));

        return $fields;
    }

    /**
     * Get the columns a request may sort by, by the name it uses.
     *
     * @return array<string, string>
     */
    public function sortableFields(): array
    {
        $fields = [];

        foreach ($this->filterableProperty('sortable') as $name => $column) {
            $fields[is_int($name) ? $column : $name] = $column;
        }

        return $fields;
    }

    /** Constrain the query by a request filter; its `included.*` conditions scope the relations the query loads. */
    public function scopeFilter(Builder $query, array $filter): void
    {
        $this->newFilterable()->filter($query, Filter::parse($filter));
    }

    /**
     * Order the query by a request sort, replacing the order it has.
     *
     * @param array<string, mixed> $context Passed on to the sort resolvers.
     */
    public function scopeSort(Builder $query, ?string $sort, array $context = []): void
    {
        if ($sort) {
            $this->newFilterable()->sort($query, $sort, $context);
        }
    }

    /** Load the relations scoped by `included.*` conditions, leaving the loaded ones as they are. */
    public function loadIncludedRelations(array $filter): static
    {
        foreach ($this->newFilterable()->included($this, Filter::parse($filter)->included) as $relation => $constrain) {
            if (! $this->relationLoaded($relation)) {
                // Not eager-loaded: that starts from an empty model, while a relation may be built from what this one holds.
                $this->setRelation($relation, tap($this->{$relation}(), $constrain)->getResults());
            }
        }

        return $this;
    }

    /** Load the relations scoped by `included.*` conditions, with one query per relation for the whole collection. */
    public static function loadIncludedRelationsForMany($models, array $filter): void
    {
        $model = $models->first();

        if ($model !== null) {
            $models->loadMissing($model->newFilterable()->included($model, Filter::parse($filter)->included));
        }
    }

    /** Determine whether this model instance satisfies the given filter conditions. */
    public function matchesFilter(array $filter): bool
    {
        return $this->newQuery()->whereKey($this->getKey())->filter($filter)->exists();
    }

    private function newFilterable(): Filterable
    {
        return new Filterable($this->filterableFields(), $this->sortableFields(), $this->filterableProperty('resolvers'));
    }

    /** Read an array property of the model, which may also have an attribute of that name. */
    private function filterableProperty(string $name): array
    {
        return property_exists($this, $name) && is_array($this->{$name}) ? $this->{$name} : [];
    }
}
