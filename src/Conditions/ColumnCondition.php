<?php

declare(strict_types=1);

namespace Jurager\Filterable\Conditions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Jurager\Filterable\Exceptions\InvalidBetweenOperandException;
use Jurager\Filterable\Exceptions\OperatorNotAllowedException;
use Jurager\Filterable\Exceptions\TooManyValuesException;
use Jurager\Filterable\Support\FilterOperator;

/** Turns the value of one filter into conditions on a column. */
final class ColumnCondition
{
    /** The most values one list may hold. */
    public const int MAX_VALUES = 500;

    /** The casts of a column that holds dates. */
    private const array DATE_CASTS = [
        'date',
        'datetime',
        'custom_datetime',
        'immutable_date',
        'immutable_datetime',
        'immutable_custom_datetime',
    ];

    /** A date with a time and a time zone, given as an offset or by name. */
    private const string DATE_WITH_TIMEZONE = '/^\s*[1-9]\d{3}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?\s*([+-][\d:]+|[A-Z][A-Z_\/-]*)\s*$/i';

    /**
     * Apply a plain value, a list, or a map of operators to operands.
     *
     * @param list<string> $allowed
     */
    public static function apply(Builder $query, Model $model, string $column, array $allowed, mixed $value): void
    {
        if (self::isDate($model, Str::afterLast($column, '.'))) {
            $value = self::toAppTimezone($value);
        }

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

    /** Determine whether the model keeps dates in the column. */
    private static function isDate(Model $model, string $column): bool
    {
        return in_array($column, [$model->getCreatedAtColumn(), $model->getUpdatedAtColumn()], true)
            || $model->hasCast($column, self::DATE_CASTS);
    }

    /** Move the dates that name a time zone to the one of the application. */
    private static function toAppTimezone(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::toAppTimezone(...), $value);
        }

        if (! is_string($value)) {
            return $value;
        }

        if (str_contains($value, ',')) {
            return implode(',', array_map(self::toAppTimezone(...), explode(',', $value)));
        }

        if (! self::hasTimezone($value)) {
            return $value;
        }

        $date = Carbon::parse($value)->setTimezone(date_default_timezone_get());

        return $date->format($date->micro === 0 ? 'Y-m-d H:i:s' : 'Y-m-d H:i:s.u');
    }

    /** Determine whether the value is an existing date that names an existing time zone. */
    private static function hasTimezone(string $value): bool
    {
        if (! preg_match(self::DATE_WITH_TIMEZONE, $value)) {
            return false;
        }

        $date = date_parse($value);

        return $date['is_localtime']
            && $date['error_count'] === 0
            && checkdate($date['month'], $date['day'], $date['year']);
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
