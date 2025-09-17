<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Inventory extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'quantity',
        'version',
        'reserved',
    ];

    /**
     * 재고와 상품 간의 관계 정의
     */
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * 비관적 락을 사용하여 재고를 감소시킵니다
     *
     * @param int $quantity 감소시킬 양
     * @return bool 성공 여부
     */
    public function decrementWithOptimisticLock($quantity)
    {
        // 낙관적 락을 사용하여 재고 업데이트
        $updated = self::where('id', $this->id)
            ->where('version', $this->version)
            ->where('quantity', '>=', $quantity)
            ->update([
                'quantity' => DB::raw("quantity - {$quantity}"),
                'version' => DB::raw("version + 1"),
            ]);

        // 업데이트 성공 시 모델 리프레시
        if ($updated) {
            $this->refresh();
            return true;
        }

        return false;
    }

    /**
     * 비관적 락을 사용하여 재고를 증가시킵니다
     *
     * @param int $quantity 증가시킬 양
     * @return bool 성공 여부
     */
    public function incrementWithOptimisticLock($quantity)
    {
        // 낙관적 락을 사용하여 재고 업데이트
        $updated = self::where('id', $this->id)
            ->where('version', $this->version)
            ->update([
                'quantity' => DB::raw("quantity + {$quantity}"),
                'version' => DB::raw("version + 1"),
            ]);

        // 업데이트 성공 시 모델 리프레시
        if ($updated) {
            $this->refresh();
            return true;
        }

        return false;
    }
}
