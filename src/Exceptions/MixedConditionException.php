<?php

declare(strict_types=1);

namespace Jurager\Filterable\Exceptions;

/** Thrown when a condition mixes operators with nested fields, so neither reading of it is certain. */
final class MixedConditionException extends FilterableException
{
    public function __construct()
    {
        parent::__construct('A filter condition mixes operators with nested fields.');
    }
}
