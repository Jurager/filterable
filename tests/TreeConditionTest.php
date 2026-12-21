<?php

declare(strict_types=1);

namespace Jurager\Filterable\Tests;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Jurager\Filterable\Exceptions\TooManyValuesException;
use Jurager\Filterable\Tests\Fixtures\TreeCategory;
use Jurager\Filterable\Tests\Fixtures\Variant;
use PHPUnit\Framework\Attributes\DataProvider;

class TreeConditionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // 1 ─ 2 ─ 3, 4 ─ 5, 6
        TreeCategory::create(['id' => 1, 'name' => 'Phones', 'children' => [
            ['id' => 2, 'name' => 'Smartphones', 'children' => [['id' => 3, 'name' => 'Foldable']]],
        ]]);
        TreeCategory::create(['id' => 4, 'name' => 'Books', 'children' => [['id' => 5, 'name' => 'Novels']]]);
        TreeCategory::create(['id' => 6, 'name' => 'Toys']);

        Schema::create('variants', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name');
        });

        Schema::create('variant_category', function (Blueprint $table): void {
            $table->unsignedBigInteger('variant_id');
            $table->unsignedBigInteger('category_id');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('variant_category');
        Schema::dropIfExists('variants');

        parent::tearDown();
    }

    public static function trees(): array
    {
        return [
            'one node'                  => ['1', [1, 2, 3]],
            'a leaf'                    => ['3', [3]],
            'several nodes'             => ['2,4', [2, 3, 4, 5]],
            'a node inside another'     => ['1,2', [1, 2, 3]],
            'the same node twice'       => ['6,6', [6]],
            'a list'                    => [['2', '6'], [2, 3, 6]],
            'a nested in'               => [['in' => '2,6'], [2, 3, 6]],
            'nothing that reads as IDs' => ['all', [1, 2, 3, 4, 5, 6]],
        ];
    }

    #[DataProvider('trees')]
    public function test_nodes_come_with_their_descendants(string|array $nodes, array $expected): void
    {
        $ids = TreeCategory::query()->filter(['id' => ['tree' => $nodes]])->orderBy('id')->pluck('id');

        $this->assertSame($expected, $ids->all());
    }

    public function test_the_nodes_take_one_query_for_the_count_and_the_page_together(): void
    {
        DB::enableQueryLog();

        $page = TreeCategory::query()->filter(['id' => ['tree' => '1,4,6']])->paginate(2);

        $this->assertSame(6, $page->total());
        $this->assertCount(3, DB::getQueryLog(), 'the nodes, the count and the page');
    }

    public function test_a_missing_node_is_not_found(): void
    {
        $this->expectException(ModelNotFoundException::class);

        TreeCategory::query()->filter(['id' => ['tree' => '1,99']])->get();
    }

    public function test_too_many_nodes_are_rejected(): void
    {
        $this->expectException(TooManyValuesException::class);

        TreeCategory::query()->filter(['id' => ['tree' => implode(',', range(1, 501))]])->get();
    }

    public function test_the_tree_narrows_the_other_conditions(): void
    {
        $ids = TreeCategory::query()->filter(['id' => ['tree' => '1,4']])->whereIn('id', [3, 5, 6])->orderBy('id')->pluck('id');

        $this->assertSame([3, 5], $ids->all());
    }

    /** matchesFilter() lets an already-resolved model (e.g. from route binding) be checked against a scope. */
    public function test_matches_filter_checks_a_resolved_model_against_a_tree_scope(): void
    {
        $this->assertTrue(TreeCategory::find(3)->matchesFilter(['id' => ['tree' => '1,6']]));
        $this->assertFalse(TreeCategory::find(5)->matchesFilter(['id' => ['tree' => '1,6']]));
    }

    /**
     * A `tree` filter through a multi-hop relation path (e.g. `parent.categories.id`) constrains
     * the *last* relation in the chain, not the first — a variant with no categories of its own
     * still matches through its parent's.
     */
    public function test_tree_operator_applies_through_a_multi_hop_relation_path(): void
    {
        $parentInTree = Variant::create(['name' => 'Parent in tree']);
        $parentInTree->categories()->attach(3);

        $parentOutsideTree = Variant::create(['name' => 'Parent outside tree']);
        $parentOutsideTree->categories()->attach(5);

        $variantInTree = Variant::create(['name' => 'Variant', 'parent_id' => $parentInTree->id]);
        Variant::create(['name' => 'Variant', 'parent_id' => $parentOutsideTree->id]);

        $results = Variant::query()->filter(['parent.categories.id' => ['tree' => '1']])->get();

        $this->assertSame([$variantInTree->id], $results->pluck('id')->all());
    }
}
