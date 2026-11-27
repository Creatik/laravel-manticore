<?php

declare(strict_types=1);

namespace Creatik\Manticore\Tests\Fixtures;

use Creatik\Manticore\Model;

class Product extends Model
{
    protected string $table = 'products';

    protected array $casts = [
        'price' => 'float',
        'active' => 'bool',
        'tags' => 'json',
    ];

    /**
     * Attributes as they would be sent to Manticore.
     *
     * @return array<string, mixed>
     */
    public function written(): array
    {
        return $this->attributesForWrite();
    }
}
