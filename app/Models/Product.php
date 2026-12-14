<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['sku', 'name', 'description', 'category', 'purchase_price', 'sale_price', 'quantity', 'alert_threshold', 'is_active'])]
class Product extends Model
{
    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'sale_price' => 'decimal:2',
            'quantity' => 'integer',
            'alert_threshold' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
