<?php

declare(strict_types=1);

namespace Jurager\Filterable\Conditions;

use Illuminate\Database\Query\Builder;
use Jurager\Filterable\Exceptions\InvalidBetweenOperandException;
use Jurager\Filterable\Exceptions\OperatorNotAllowedException;
use Jurager\Filterable\Exceptions\TooManyValuesException;
use Jurager\Filterable\Support\FilterOperator;

/** Turns the value of one filter into conditions on a column. */
final class ColumnCondition
{
    /** The most values one list may hold. */
    public const int MAX_VALUES = 500;

    /**
     * Apply a plain value, a list, or a map of operators to operands.
     *
     * @param list<string> $allowed
     */
    public static function apply(Builder $query, string $column, array $allowed, mixed $value): void
    {
        if (! is_array($value)) {
            self::equals($query, $column, $value);

            return;
        }

        if (array_is_list($value)) {
            $query->whereIn($column, self::values($value));

            return;
        }

        foreach ($value as $alias => $operand) {
            $operator = FilterOperator::fromAlias((string) $alias);

            if ($operator === null || ! in_array($operator->value, $allowed, true)) {
                throw new OperatorNotAllowedException((string) $alias);
            }

            match ($operator) {
                FilterOperator::Eq         => self::equals($query, $column, $operand),
                FilterOperator::Ne         => self::equals($query, $column, $operand, not: true),
                FilterOperator::Gt         => self::compare($query, $column, '>', $operand),
                FilterOperator::Gte        => self::compare($query, $column, '>=', $operand),
                FilterOperator::Lt         => self::compare($query, $column, '<', $operand),
                FilterOperator::Lte        => self::compare($query, $column, '<=', $operand),
                FilterOperator::Like       => self::like($query, $column, $operand),
                FilterOperator::In         => $query->whereIn($column, self::values($operand)),
                FilterOperator::Nin        => $query->whereNotIn($column, self::values($operand)),
                FilterOperator::IsNull     => $query->whereNull($column),
                FilterOperator::IsNotNull  => $query->whereNotNull($column),
                FilterOperator::Between    => $query->whereBetween($column, self::range($operator, $operand)),
                FilterOperator::NotBetween => $query->whereNotBetween($column, self::range($operator, $operand)),
                FilterOperator::Tree       => null,
            };
        }
    }

    /** Apply equality to a boolean column, ignoring a value that does not read as one. */
    public static function boolean(Builder $query, string $column, mixed $value): void
    {
        $value = is_array($value) ? ($value['eq'] ?? null) : $value;
        $value = is_scalar($value) ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;

        if ($value !== null) {
            $query->where($column, $value);
        }
    }

    /**
     * Read an operand as a list, dropping empty values.
     *
     * @return list<mixed>
     */
    public static function values(mixed $operand): array
    {
        $values = array_values(array_filter(
            is_array($operand) ? $operand : explode(',', (string) $operand),
            static fn (mixed $value): bool => $value !== '' && $value !== null,
        ));

        if (count($values) > self::MAX_VALUES) {
            throw new TooManyValuesException(self::MAX_VALUES);
        }

        return $values;
    }

    /** The word `null` stands for a missing value. */
    private static function equals(Builder $query, string $column, mixed $value, bool $not = false): void
    {
        if (is_string($value) && strtolower($value) === 'null') {
            $query->whereNull($column, not: $not);
        } else {
            self::compare($query, $column, $not ? '!=' : '=', $value);
        }
    }

    private static function compare(Builder $query, string $column, string $operator, mixed $value): void
    {
        if (is_scalar($value)) {
            $query->where($column, $operator, $value);
        }
    }

    /** Match any of the given substrings, by the ICU collation on PostgreSQL. */
    private static function like(Builder $query, string $column, mixed $operand): void
    {
        $needles = array_filter((array) $operand, is_string(...));

        if ($needles === []) {
            return;
        }

        $isPostgres = $query->getConnection()->getDriverName() === 'pgsql';

        $query->where(static function (Builder $any) use ($column, $needles, $isPostgres): void {
            foreach ($needles as $needle) {
                $isPostgres
                    ? $any->orWhereRaw("{$any->getGrammar()->wrap($column)} COLLATE \"und-x-icu\" ILIKE ?", ["%{$needle}%"])
                    : $any->orWhereLike($column, "%{$needle}%");
            }
        });
    }

    /** @return list<mixed> */
    private static function range(FilterOperator $operator, mixed $operand): array
    {
        $values = is_array($operand) ? array_values($operand) : array_map(trim(...), explode(',', (string) $operand));

        return count($values) === 2 ? $values : throw new InvalidBetweenOperandException($operator->value);
    }
}
