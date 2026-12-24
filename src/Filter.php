<?php

declare(strict_types=1);

namespace Jurager\Filterable;

use Jurager\Filterable\Exceptions\InvalidEncodingException;
use Jurager\Filterable\Exceptions\MixedConditionException;
use Jurager\Filterable\Support\FilterOperator;

/** The conditions of a request filter, by dotted field path. */
final readonly class Filter
{
    /** Marks the conditions that scope an eager-loaded relation instead of the query. */
    private const string INCLUDED_PREFIX = 'included.';

    /**
     * @param array<array-key, mixed> $conditions
     * @param list<array<array-key, mixed>> $orGroups Any group must match, by all of its conditions.
     * @param list<array<array-key, mixed>> $andGroups Every group must match, by any of its conditions.
     * @param array<string, mixed> $included Conditions of the `included.*` paths, without the prefix.
     */
    public function __construct(
        public array $conditions = [],
        public array $orGroups = [],
        public array $andGroups = [],
        public array $included = [],
    ) {
    }

    /** Read the `filter` parameter of a request, without its empty values. */
    public static function parse(array $raw): self
    {
        if (! mb_check_encoding($raw, 'UTF-8')) {
            throw new InvalidEncodingException();
        }

        ['or' => $or, 'and' => $and] = $raw + ['or' => null, 'and' => null];
        unset($raw['or'], $raw['and']);

        // A map under `or` is a list of single conditions.
        if (is_array($or) && ! array_is_list($or)) {
            $or = self::isOperatorMap($or) ? [] : array_map(static fn (int|string $field, mixed $value): array => [$field => $value], array_keys($or), $or);
        }

        $conditions = [];
        $included   = [];

        foreach (self::flatten(self::withoutEmpty($raw)) as $path => $value) {
            if (is_string($path) && str_starts_with($path, self::INCLUDED_PREFIX)) {
                $included[substr($path, strlen(self::INCLUDED_PREFIX))] = $value;
            } else {
                $conditions[$path] = $value;
            }
        }

        return new self(
            conditions: $conditions,
            orGroups:   self::groups($or),
            andGroups:  is_array($and) && array_is_list($and) ? self::groups($and) : [],
            included:   $included,
        );
    }

    /**
     * Read a key of the conditions as a list of positive integer IDs.
     *
     * @return list<int>
     */
    public static function ids(array $conditions, string $key): array
    {
        $value = $conditions[$key] ?? null;

        if (is_array($value) && ! array_is_list($value)) {
            $value = $value['in'] ?? $value['eq'] ?? null;
        }

        $items = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_filter(array_map(intval(...), $items), static fn (int $id): bool => $id > 0));
    }

    /**
     * Get a copy with the conditions and every group passed through the callback.
     *
     * @param callable(array<array-key, mixed>): array<array-key, mixed> $callback
     */
    public function map(callable $callback): self
    {
        return new self($callback($this->conditions), array_map($callback, $this->orGroups), array_map($callback, $this->andGroups), $this->included);
    }

    /** @return list<array<array-key, mixed>> */
    private static function groups(mixed $groups): array
    {
        $groups = array_filter((array) $groups, is_array(...));

        return array_values(array_filter(array_map(static fn (array $group): array => self::flatten(self::withoutEmpty($group)), $groups)));
    }

    /** Flatten bracket-format paths of any depth to dot notation; the later of two equal paths wins. */
    private static function flatten(array $values, string $prefix = ''): array
    {
        $result = [];

        foreach ($values as $key => $value) {
            $path = $prefix === '' ? $key : "{$prefix}.{$key}";

            if (! is_string($path) || ! is_array($value) || array_is_list($value) || self::isOperatorMap($value)) {
                $result[$path] = $value;

                continue;
            }

            // Read as a path, the operators would become unknown fields and their conditions would be dropped.
            if (self::hasOperator($value)) {
                throw new MixedConditionException();
            }

            $result = array_replace($result, self::flatten($value, $path));
        }

        return $result;
    }

    /** Drop nulls, empty strings and the arrays left with nothing in them. */
    private static function withoutEmpty(array $values): array
    {
        $isList = array_is_list($values);
        $result = [];

        foreach ($values as $key => $value) {
            if (is_array($value) && ! $isList) {
                $value = self::withoutEmpty($value);
            }

            if ($value !== null && $value !== '' && $value !== []) {
                $result[$key] = $value;
            }
        }

        return $isList ? array_values($result) : $result;
    }

    private static function isOperatorMap(array $value): bool
    {
        return $value !== [] && array_all($value, static fn (mixed $_, int|string $key): bool => FilterOperator::fromAlias((string) $key) !== null);
    }

    private static function hasOperator(array $value): bool
    {
        return array_any($value, static fn (mixed $_, int|string $key): bool => FilterOperator::fromAlias((string) $key) !== null);
    }
}
