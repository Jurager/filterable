<?php

declare(strict_types=1);

namespace Jurager\Filterable\Tests;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Jurager\Filterable\Tests\Fixtures\Post;
use PHPUnit\Framework\Attributes\DataProvider;

class PageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Alpha', 'Beta', 'Gamma', 'Delta', 'Epsilon'] as $title) {
            Post::create(['title' => $title, 'price' => 10]);
        }
    }

    /** @return array<string, array{int, int, list<string>, bool}> */
    public static function pages(): array
    {
        return [
            'the only page' => [1, 10, ['Alpha', 'Beta', 'Gamma', 'Delta', 'Epsilon'], false],
            'a full page' => [1, 2, ['Alpha', 'Beta'], true],
            'the last page' => [3, 2, ['Epsilon'], false],
            'a last page that is full' => [1, 5, ['Alpha', 'Beta', 'Gamma', 'Delta', 'Epsilon'], true],
            'a page past the end' => [4, 2, [], true],
        ];
    }

    /** @param  list<string>  $titles */
    #[DataProvider('pages')]
    public function test_the_matches_are_counted_only_when_the_page_does_not_show_their_number(int $number, int $perPage, array $titles, bool $isCounted): void
    {
        $page = $this->pageOf($number, $perPage, static fn () => Post::query()->sort('id'), $queries);

        $this->assertSame($titles, $page->pluck('title')->all());
        $this->assertSame(5, $page->total());
        $this->assertSame([$number, $perPage], [$page->currentPage(), $page->perPage()]);
        $this->assertCount($isCounted ? 2 : 1, $queries);
    }

    public function test_an_empty_list_has_no_matches(): void
    {
        $page = $this->pageOf(1, 2, static fn () => Post::query()->filter(['title' => ['eq' => 'Omega']]), $queries);

        $this->assertSame(0, $page->total());
        $this->assertCount(1, $queries);
    }

    public function test_the_filter_applies_to_the_page_and_to_the_count(): void
    {
        $page = $this->pageOf(1, 1, static fn () => Post::query()->filter(['title' => ['like' => 'ta']])->sort('-id'), $queries);

        $this->assertSame(['Delta'], $page->pluck('title')->all());
        $this->assertSame(2, $page->total());
    }

    private function pageOf(int $number, int $perPage, callable $query, ?array &$queries): LengthAwarePaginator
    {
        Paginator::currentPageResolver(static fn (): int => $number);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $page = $query()->page($perPage);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        return $page;
    }
}
