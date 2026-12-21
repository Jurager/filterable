<?php

declare(strict_types=1);

namespace Jurager\Filterable\Tests\Fixtures;

use Aimeos\Nestedset\NodeTrait;
use Illuminate\Database\Eloquent\Model;
use Jurager\Filterable\Concerns\HasFilterable;

class TreeCategory extends Model
{
    use HasFilterable;
    use NodeTrait;

    public $timestamps = false;

    protected $table = 'tree_categories';

    protected $guarded = [];

    protected array $filterable = [
        'id' => ['in', 'tree'],
    ];
}
