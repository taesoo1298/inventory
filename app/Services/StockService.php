<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Inventory;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class StockService
{
    protected $cacheService;

    /**
     * 생성자
     *
     * @param StockCacheService $cacheService
     */
    public function __construct(StockCacheService $cacheService)
    {
        $this->cacheService = $cacheService;
    }

    /**
     * 상품 재고를 체크합니다. (1차 방어선: Redis 캐시)
     *
     * @param string $sku 상품 SKU
     * @param int $quantity 필요한 수량
     * @return bool 재고 충분 여부
     */
    public function checkStock(string $sku, int $quantity): bool
    {
        // 1. Redis 캐시에서 재고 확인
        $cachedStock = $this->cacheService->getStockCache($sku);

        // 캐시된 재고가 있으면 비교
        if ($cachedStock !== null) {
            return $cachedStock >= $quantity;
        }

        // 2. 캐시가 없으면 DB에서 조회하여 캐시 업데이트
        $product = Product::where('sku', $sku)->first();
        if (!$product || !$product->inventory) {
            return false;
        }

        // 캐시 업데이트
        $this->cacheService->setStockCache($sku, $product->inventory->quantity);

        // 재고 충분 여부 반환
        return $product->inventory->quantity >= $quantity;
    }

    /**
     * 상품 재고를 감소시킵니다. (모든 방어선 적용)
     *
     * @param string $sku 상품 SKU
     * @param int $quantity 감소시킬 양
     * @param int $maxRetries 최대 재시도 횟수
     * @return bool 성공 여부
     */
    public function decrementStock(string $sku, int $quantity, int $maxRetries = 3): bool
    {
        // 1. 1차 방어선: Redis 캐시에서 재고 감소 시도
        if (!$this->cacheService->decrementStock($sku, $quantity)) {
            Log::info("캐시에서 재고 감소 실패 - 재고 부족: {$sku}, 요청 수량: {$quantity}");
            return false;
        }

        // 2. 2차 방어선: 분산 락 획득 (임계 영역 보호)
        $lockAcquired = $this->cacheService->acquireLock($sku);
        if (!$lockAcquired) {
            // 락 획득 실패 시 캐시 재고 원복
            $this->cacheService->incrementStock($sku, $quantity);
            Log::warning("분산 락 획득 실패: {$sku}");
            return false;
        }

        try {
            // 3. 3차 방어선: 데이터베이스에서 낙관적 락으로 재고 감소
            $product = Product::where('sku', $sku)->first();
            if (!$product || !$product->inventory) {
                throw new \Exception("상품 또는 재고 정보 없음: {$sku}");
            }

            $inventory = $product->inventory;

            // 낙관적 락을 사용한 재고 감소 시도
            $retryCount = 0;
            $success = false;

            while (!$success && $retryCount < $maxRetries) {
                // 재고 충분한지 확인
                if ($inventory->quantity < $quantity) {
                    throw new \Exception("DB 재고 부족: {$sku}, 현재 재고: {$inventory->quantity}, 요청 수량: {$quantity}");
                }

                // 낙관적 락을 사용하여 재고 감소 시도
                $success = $inventory->decrementWithOptimisticLock($quantity);

                if (!$success) {
                    // 실패 시 인벤토리 데이터 다시 로드
                    $inventory->refresh();
                    $retryCount++;
                    Log::info("낙관적 락 충돌로 재시도 ({$retryCount}/{$maxRetries}): {$sku}");

                    // 약간의 지연 후 재시도 (충돌 방지)
                    usleep(rand(10000, 50000)); // 10~50ms
                }
            }

            if (!$success) {
                throw new \Exception("최대 재시도 횟수 초과: {$sku}");
            }

            // 캐시 업데이트 (새 재고로)
            $this->cacheService->setStockCache($sku, $inventory->quantity);

            return true;
        } catch (\Exception $e) {
            // 오류 발생 시 캐시 재고 원복
            $this->cacheService->incrementStock($sku, $quantity);
            Log::error('재고 감소 실패: ' . $e->getMessage(), [
                'sku' => $sku,
                'quantity' => $quantity,
            ]);
            return false;
        } finally {
            // 락 해제
            $this->cacheService->releaseLock($sku);
        }
    }

    /**
     * 상품 재고를 증가시킵니다.
     *
     * @param string $sku 상품 SKU
     * @param int $quantity 증가시킬 양
     * @return bool 성공 여부
     */
    public function incrementStock(string $sku, int $quantity): bool
    {
        try {
            // 1. 분산 락 획득
            $lockAcquired = $this->cacheService->acquireLock($sku);
            if (!$lockAcquired) {
                Log::warning("분산 락 획득 실패 (재고 증가): {$sku}");
                return false;
            }

            // 2. 데이터베이스 재고 증가
            $product = Product::where('sku', $sku)->first();
            if (!$product || !$product->inventory) {
                throw new \Exception("상품 또는 재고 정보 없음: {$sku}");
            }

            $inventory = $product->inventory;
            $success = $inventory->incrementWithOptimisticLock($quantity);

            if (!$success) {
                throw new \Exception("낙관적 락으로 재고 증가 실패: {$sku}");
            }

            // 3. 캐시 업데이트
            $this->cacheService->incrementStock($sku, $quantity);

            return true;
        } catch (\Exception $e) {
            Log::error('재고 증가 실패: ' . $e->getMessage(), [
                'sku' => $sku,
                'quantity' => $quantity,
            ]);
            return false;
        } finally {
            // 락 해제
            $this->cacheService->releaseLock($sku);
        }
    }

    /**
     * Redis 캐시와 DB 재고를 동기화합니다.
     *
     * @param string|null $sku 특정 SKU만 동기화하려면 지정
     * @return int 동기화된 상품 수
     */
    public function syncStockCache(?string $sku = null): int
    {
        try {
            $query = Product::with('inventory');

            if ($sku) {
                $query->where('sku', $sku);
            }

            $products = $query->get();
            $count = 0;

            foreach ($products as $product) {
                if ($product->inventory) {
                    $this->cacheService->setStockCache(
                        $product->sku,
                        $product->inventory->quantity
                    );
                    $count++;
                }
            }

            return $count;
        } catch (\Exception $e) {
            Log::error('재고 캐시 동기화 실패: ' . $e->getMessage());
            return 0;
        }
    }
}
