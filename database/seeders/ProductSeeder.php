<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Inventory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Seed the product data.
     */
    public function run(): void
    {
        // 재고가 다양한 50개의 일반 상품 생성
        Product::factory()
            ->count(50)
            ->has(
                Inventory::factory()->state(function (array $attributes, Product $product) {
                    return [
                        'quantity' => rand(10, 1000)
                    ];
                })
            )
            ->create();

        // 테스트용 특별 상품들 생성 (정확한 SKU와 재고량 지정)
        $specialProducts = [
            [
                'name' => '테스트 상품 A (많은 재고)',
                'sku' => 'TEST-A-10000',
                'description' => '재고가 많은 테스트 상품입니다.',
                'price' => 100.00,
                'inventory' => 10000
            ],
            [
                'name' => '테스트 상품 B (적은 재고)',
                'sku' => 'TEST-B-0050',
                'description' => '재고가 적은 테스트 상품입니다.',
                'price' => 200.00,
                'inventory' => 50
            ],
            [
                'name' => '테스트 상품 C (매우 적은 재고)',
                'sku' => 'TEST-C-0005',
                'description' => '재고가 매우 적은 테스트 상품입니다.',
                'price' => 300.00,
                'inventory' => 5
            ],
            [
                'name' => '테스트 상품 D (재고 없음)',
                'sku' => 'TEST-D-0000',
                'description' => '재고가 없는 테스트 상품입니다.',
                'price' => 400.00,
                'inventory' => 0
            ],
        ];

        foreach ($specialProducts as $productData) {
            $inventoryQty = $productData['inventory'];
            unset($productData['inventory']);

            $product = Product::create($productData);

            Inventory::create([
                'product_id' => $product->id,
                'quantity' => $inventoryQty,
                'version' => 1,
                'reserved' => 0
            ]);
        }
    }
}
