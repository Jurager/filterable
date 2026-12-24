<?php

declare(strict_types=1);

namespace Jurager\Filterable\Tests;

use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

class RejectedValueTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->get('/rejected/{state}', static function (string $state): never {
            // The code of a PDOException is the SQLSTATE, which its constructor cannot take.
            $error = new class ($state) extends PDOException {
                public function __construct(string $state)
                {
                    parent::__construct("SQLSTATE[{$state}]");

                    $this->code = $state;
                }
            };

            throw new QueryException('pgsql', 'select * from "posts" where "id" = ?', ['abc'], $error);
        });
    }

    public static function errors(): array
    {
        return [
            'a value of the filter' => ['22P02', 'filter[id]=abc', 400],
            'one value of a list' => ['22P02', 'filter[id][in]=5,abc', 400],
            'a value inside a group' => ['22007', 'filter[or][0][created_at][gte]=abc', 400],
            'an unknown time zone' => ['22023', 'filter[created_at][gte]=abc', 400],
            'a time zone offset out of range' => ['22009', 'filter[created_at][gte]=abc', 400],
            'a value the filter did not send' => ['22P02', 'filter[id]=5', 500],
            'a request without a filter' => ['22P02', 'page=1', 500],
            'another database error' => ['23505', 'filter[id]=abc', 500],
        ];
    }

    #[DataProvider('errors')]
    public function test_a_database_error_is_the_clients_one_only_when_a_filter_value_caused_it(string $state, string $query, int $status): void
    {
        $this->getJson("/rejected/{$state}?{$query}")->assertStatus($status);
    }
}
