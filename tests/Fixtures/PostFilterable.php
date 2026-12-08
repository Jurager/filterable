<?php

declare(strict_types=1);

namespace Jurager\Filterable\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Jurager\Filterable\Filterable;

class PostFilterable extends Filterable
{
    protected array $filterable = [
        'title'                 => ['eq', 'like', 'ne'],
        'status'                => ['eq', 'in', 'nin'],
        'price'                 => ['eq', 'gt', 'gte', 'lt', 'lte', 'between', 'not_between'],
        'is_active',
        'published_at'          => ['null', 'not_null'],
        'category.name'         => ['eq', 'like'],
        'tags.name'             => ['eq', 'in'],
        'tags.id'               => ['eq', 'in'],
        'tags.pivot.weight'     => ['gte', 'lte'],
        'tags.weight'           => ['gte', 'lte'],
        'prices.price_type_id'  => ['eq', 'in'],
        'prices.amount'         => ['gte', 'lte'],
    ];

    protected array $sortable = ['id', 'title', 'price', 'created_at'];

    public function __construct()
    {
        parent::__construct();

        $this->addSortResolver(new RecordingSortResolver());
    }

    /**
     * Custom filter method — dispatched for the 'featured' key, which is
     * intentionally absent from $filterable.
     */
    protected function filterFeatured(Builder $query, mixed $value): void
    {
        if ($value) {
            $query->where('is_active', true)->where('price', '>', 100);
        }
    }
}
