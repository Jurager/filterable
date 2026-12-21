<?php

declare(strict_types=1);

namespace Jurager\Filterable\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Jurager\Filterable\Concerns\HasFilterable;

class Article extends Model
{
    use HasFilterable;

    protected $table = 'posts';

    public $timestamps = true;

    protected $guarded = [];

    protected array $filterable = [
        'title'  => ['eq', 'like'],
        'status' => ['eq'],
    ];

    /** One class serving both FilterResolver and SortResolver. */
    protected array $resolvers = [CheapResolver::class];
}
