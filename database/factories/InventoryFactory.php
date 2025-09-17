<?php

namespace Database\Factories;

use App\Models\Inventory;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Inventory>
 */
class InventoryFactory extends Factory
{
    /**
     * 팩토리가 생성할 모델 클래스.
     *
     * @var string
     */
    protected $model = Inventory::class;

    /**
     * 모델의 기본 상태 정의.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'quantity' => $this->faker->numberBetween(0, 1000),
            'version' => 1,
            'reserved' => 0,
        ];
    }
}
