<?php

declare(strict_types=1);

namespace Jurager\Filterable\Tests;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Route;
use Jurager\Filterable\Http\Middleware\JsonApiPagination;

class JsonApiPaginationTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $items = static function () {
            $paginator = new LengthAwarePaginator([], 30, 10, null, ['path' => LengthAwarePaginator::resolveCurrentPath()]);

            return ['path' => $paginator->path(), 'page' => $paginator->currentPage()];
        };

        Route::get('/api/items', $items)->middleware(JsonApiPagination::class);
        Route::get('/api/plain-items', $items);

        Route::get('/api/products', static fn () => JsonResource::collection(new LengthAwarePaginator([['id' => 1]], 30, 10, 2, ['path' => LengthAwarePaginator::resolveCurrentPath()])))
            ->middleware(JsonApiPagination::class);

        Route::get('/api/simple-products', static fn () => JsonResource::collection(new Paginator([['id' => 1], ['id' => 2]], 1, 2, ['path' => Paginator::resolveCurrentPath()])))
            ->middleware(JsonApiPagination::class);

        Route::get('/api/plain-products', static fn () => JsonResource::collection(new LengthAwarePaginator([['id' => 1]], 30, 10, 2, ['path' => LengthAwarePaginator::resolveCurrentPath()])));
    }

    public function test_reads_the_page_from_the_json_api_page_parameter(): void
    {
        $this->getJson('/api/items?page[number]=3')->assertJsonPath('page', 3);
        $this->getJson('/api/items?page[number]=abc')->assertJsonPath('page', 1);
    }

    public function test_links_carry_page_number_and_meta_the_total(): void
    {
        $this->getJson('/api/products')
            ->assertJsonPath('links.next', 'http://localhost/api/products?page[number]=3')
            ->assertJsonPath('meta', ['total' => 30]);
    }

    public function test_simple_pagination_is_linked_the_same_way(): void
    {
        $this->getJson('/api/simple-products?sort=id')
            ->assertJsonPath('links.prev', 'http://localhost/api/simple-products?sort=id&page[number]=1')
            ->assertJsonPath('links.next', 'http://localhost/api/simple-products?sort=id&page[number]=3');
    }

    public function test_links_keep_the_rest_of_the_request_query(): void
    {
        $this->getJson('/api/products?filter[status]=active&sort=-id&page[number]=2&page[size]=10&currency_id=2')
            ->assertJsonPath('links.prev', 'http://localhost/api/products?filter[status]=active&sort=-id&page[number]=1&page[size]=10&currency_id=2')
            ->assertJsonPath('links.next', 'http://localhost/api/products?filter[status]=active&sort=-id&page[number]=3&page[size]=10&currency_id=2');
    }

    public function test_nothing_of_a_json_api_request_outlives_it(): void
    {
        $this->getJson('/api/items?page[number]=3');

        // A request that does not pass the middleware paginates as Laravel does.
        $this->getJson('/api/plain-items?page=2')
            ->assertJsonPath('path', 'http://localhost/api/plain-items')
            ->assertJsonPath('page', 2);

        $this->getJson('/api/plain-products')
            ->assertJsonPath('links.next', 'http://localhost/api/plain-products?page=3')
            ->assertJsonPath('meta.current_page', 2);
    }
}
