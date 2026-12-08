<?php

declare(strict_types=1);

namespace Jurager\Filterable;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\ServiceProvider;
use Jurager\Filterable\Exceptions\InvalidValueException;
use PDOException;

class FilterableServiceProvider extends ServiceProvider
{
    /** Container tag used to auto-wire custom resolvers. */
    public const string RESOLVER_TAG = 'filterable.resolvers';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/filterable.php', 'filterable');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/filterable.php' => config_path('filterable.php'),
        ], 'filterable-config');
        
        $this->callAfterResolving(ExceptionHandler::class, static function (ExceptionHandler $handler): void {
            if (method_exists($handler, 'map')) {
                $handler->map(PDOException::class, InvalidValueException::fromDatabase(...));
            }
        });
    }
}
