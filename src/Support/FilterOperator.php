<?php

declare(strict_types=1);

namespace Jurager\Filterable\Support;

/** Supported filter operators and their symbolic aliases. */
enum FilterOperator: string
{
    case Eq         = 'eq';
    case Ne         = 'ne';
    case Gt         = 'gt';
    case Gte        = 'gte';
    case Lt         = 'lt';
    case Lte        = 'lte';
    case Like       = 'like';
    case In         = 'in';
    case Nin        = 'nin';
    case IsNull     = 'null';
    case IsNotNull  = 'not_null';
    case Between    = 'between';
    case NotBetween = 'not_between';
    case Tree       = 'tree';

    /** Resolve a canonical or symbolic alias to its corresponding enum case. */
    public static function fromAlias(string $alias): ?self
    {
        return match ($alias) {
            '='  => self::Eq,
            '!=' => self::Ne,
            '>'  => self::Gt,
            '>=' => self::Gte,
            '<'  => self::Lt,
            '<=' => self::Lte,
            default => self::tryFrom($alias),
        };
    }
}
