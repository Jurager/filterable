<?php

declare(strict_types=1);

namespace Jurager\Filterable\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/** Base exception for filter parsing and application errors; the application renders it like any other 400. */
abstract class FilterableException extends BadRequestHttpException implements ShouldntReport
{
}