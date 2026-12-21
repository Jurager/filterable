<?php

declare(strict_types=1);

namespace Jurager\Filterable;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Jurager\Filterable\Exceptions\InvalidValueException;
use PDOException;

class FilterableServiceProvider extends ServiceProvider
{
    /** Container tag used to auto-wire custom resolvers. */
    public const string RESOLVER_TAG = 'filterable.resolvers';

    public function boot(): void
    {
        $this->callAfterResolving(ExceptionHandler::class, static function (ExceptionHandler $handler): void {
            if (method_exists($handler, 'map')) {
                $handler->map(PDOException::class, InvalidValueException::fromDatabase(...));
            }
        });

        // Paginates like paginate(), counting the matches only when the page does not show how many there are.
        Builder::macro('page', function (int $perPage): LengthAwarePaginator {
            /** @var Builder $this */
            $page  = Paginator::resolveCurrentPage();
            $items = $this->clone()->forPage($page, $perPage)->get();

            // A page that is not full is the last one.
            $isLast = $items->count() < $perPage && ($page === 1 || $items->isNotEmpty());
            $total  = $isLast ? ($page - 1) * $perPage + $items->count() : $this->toBase()->getCountForPagination();

            return new LengthAwarePaginator($items, $total, $perPage, $page, ['path' => Paginator::resolveCurrentPath()]);
        });
    }
}
