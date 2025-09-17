<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'sku',
        'description',
        'price',
    ];

    /**
     * 상품과 재고 간의 관계 정의
     */
    public function inventory()
    {
        return $this->hasOne(Inventory::class);
    }
}
