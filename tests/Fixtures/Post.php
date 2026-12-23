<?php

declare(strict_types=1);

namespace Jurager\Filterable\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Jurager\Filterable\Concerns\HasFilterable;

class Post extends Model
{
    use HasFilterable;

    public $timestamps = true;

    protected $guarded = [];

    protected $casts = [
        'is_active'    => 'boolean',
        'published_at' => 'datetime',
    ];

    protected array $filterable = [
        'title'                 => ['eq', 'like', 'ne'],
        'status'                => ['eq', 'in', 'nin'],
        'price'                 => ['eq', 'gt', 'gte', 'lt', 'lte', 'between', 'not_between'],
        'is_active',
        'published_at'          => ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'in', 'nin', 'between', 'not_between', 'null', 'not_null'],
        'created_at'            => ['gte'],
        'category.name'         => ['eq', 'like'],
        'tags.name'             => ['eq', 'in'],
        'tags.id'               => ['eq', 'in'],
        'tags.pivot.weight'     => ['gte', 'lte'],
        'tags.weight'           => ['gte', 'lte'],
        'labels.id'             => ['eq'],
        'labels.created_at'     => ['gte', 'null'],
        'labels.pivot.created_at' => ['gte'],
        'prices.price_type_id'  => ['eq', 'in'],
        'prices.amount'         => ['gte', 'lte'],
        'own_prices.price_type_id' => ['in'],
    ];

    protected array $sortable = ['id', 'title', 'price', 'created_at'];

    protected array $resolvers = [RecordingSortResolver::class];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'post_tag')->withPivot('weight');
    }

    /** A pivot with the ID and timestamps of its own. */
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'post_tag')->withPivot('id')->withTimestamps();
    }

    /** Built from an attribute of the model, so an empty one cannot stand in for it. */
    public function own_prices(): HasMany
    {
        return $this->hasMany(Price::class)->where('amount', '<=', (float) $this->price);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(Price::class);
    }
}
