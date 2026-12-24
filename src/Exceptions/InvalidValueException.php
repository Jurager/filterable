<?php

declare(strict_types=1);

namespace Jurager\Filterable\Exceptions;

use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use PDOException;

/** Thrown instead of the database error a filter value raised by not fitting its column. */
final class InvalidValueException extends FilterableException
{
    public function __construct()
    {
        parent::__construct('A filter value does not match the type of its column.');
    }

    /** Replace a database error caused by a value of the request's filter; any other stays as it is. */
    public static function fromDatabase(PDOException $e): PDOException|self
    {
        if (! $e instanceof QueryException || ! in_array((string) $e->getCode(), ['22P02', '22007', '22008', '22009', '22003', '22023'], true)) {
            return $e;
        }

        $sent     = array_map(trim(...), explode(',', implode(',', Arr::flatten((array) request()->input('filter')))));
        $rejected = array_map(strval(...), array_filter($e->getBindings(), is_scalar(...)));

        return array_intersect($rejected, $sent) === [] ? $e : new self();
    }
}
