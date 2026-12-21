<?php

declare(strict_types=1);

namespace Jurager\Filterable\Tests;

use Illuminate\Database\Eloquent\Builder;
use Jurager\Filterable\Contracts\FilterResolver;
use Jurager\Filterable\Filter;
use Jurager\Filterable\Filterable;
use Jurager\Filterable\Tests\Fixtures\Category;
use Jurager\Filterable\Tests\Fixtures\CheapResolver;
use Jurager\Filterable\Tests\Fixtures\Post;

class ResolversTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $electronics = Category::create(['name' => 'Electronics']);

        Post::create(['title' => 'Cheap', 'price' => 20.00]);
        Post::create(['title' => 'Mid', 'price' => 90.00]);
        Post::create(['title' => 'Expensive', 'price' => 200.00, 'category_id' => $electronics->id]);
    }

    public function test_resolver_handles_an_undeclared_field(): void
    {
        $resolver = new class () implements FilterResolver {
            public function filter(Builder $query, string $field, mixed $value): bool
            {
                if ($field !== 'price_range') {
                    return false;
                }

                [$min, $max] = explode(',', (string) $value, 2);
                $query->whereBetween('price', [(float) $min, (float) $max]);

                return true;
            }
        };

        $filterable = new Filterable(resolvers: [$resolver]);

        $query = Post::query();
        $filterable->filter($query, Filter::parse(['price_range' => '50,150']));

        $this->assertSame(['Mid'], $query->pluck('title')->all());
    }

    public function test_resolver_is_skipped_for_declared_fields(): void
    {
        $resolver = new class () implements FilterResolver {
            public bool $called = false;

            public function filter(Builder $query, string $field, mixed $value): bool
            {
                $this->called = true;

                return false;
            }
        };

        $filterable = new Filterable(['title' => ['eq']], resolvers: [$resolver]);

        $query = Post::query();
        $filterable->filter($query, Filter::parse(['title' => 'Mid']));

        $this->assertFalse($resolver->called);
        $this->assertSame(['Mid'], $query->pluck('title')->all());
    }

    public function test_resolvers_are_not_built_for_declared_fields(): void
    {
        $this->app->bind(CheapResolver::class, fn () => $this->fail('No condition needs a resolver.'));

        $filterable = new Filterable(['title' => ['eq']], ['title' => 'title'], [CheapResolver::class]);

        $query = Post::query();
        $filterable->filter($query, Filter::parse(['title' => 'Mid']));
        $filterable->sort($query, '-title');

        $this->assertSame(['Mid'], $query->pluck('title')->all());
    }

    public function test_resolver_handles_an_undeclared_field_of_a_declared_relation(): void
    {
        $resolver = new class () implements FilterResolver {
            public function filter(Builder $query, string $field, mixed $value): bool
            {
                if ($field !== 'category.custom') {
                    return false;
                }

                $query->whereHas('category', fn (Builder $q) => $q->where('name', $value));

                return true;
            }
        };

        $filterable = new Filterable(['category.name' => ['eq']], resolvers: [$resolver]);

        $query = Post::query();
        $filterable->filter($query, Filter::parse(['category.custom' => 'Electronics']));

        $this->assertSame(['Expensive'], $query->pluck('title')->all());
    }

    public function test_resolver_gets_only_relations_with_declared_fields(): void
    {
        $resolver = new class () implements FilterResolver {
            public array $names = [];

            public function filter(Builder $query, string $field, mixed $value): bool
            {
                $this->names[] = $field;

                return true;
            }
        };

        $filterable = new Filterable(['category.name' => ['eq']], resolvers: [$resolver]);

        $filterable->filter(Post::query(), Filter::parse(['category.custom' => 'x', 'delete.custom' => 'x', 'cat.custom' => 'x']));

        $this->assertSame(['category.custom'], $resolver->names);
    }
}
