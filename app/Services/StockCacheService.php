<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

class StockCacheService
{
    /**
     * Redis 키 prefix
     */
    const STOCK_PREFIX = 'stock:';
    const LOCK_PREFIX = 'lock:';

    /**
     * Redis에 상품 재고를 설정합니다.
     *
     * @param string $sku 상품 SKU
     * @param int $quantity 재고 수량
     * @return bool 성공 여부
     */
    public function setStockCache(string $sku, int $quantity): bool
    {
        try {
            Redis::set($this->getStockKey($sku), $quantity);
            return true;
        } catch (\Exception $e) {
            Log::error('Redis 재고 설정 오류: ' . $e->getMessage(), [
                'sku' => $sku,
                'quantity' => $quantity
            ]);
            return false;
        }
    }

    /**
     * Redis에서 상품 재고를 조회합니다.
     *
     * @param string $sku 상품 SKU
     * @return int|null 재고 수량 또는 null (오류 시)
     */
    public function getStockCache(string $sku): ?int
    {
        try {
            $stock = Redis::get($this->getStockKey($sku));
            return $stock !== false ? (int)$stock : null;
        } catch (\Exception $e) {
            Log::error('Redis 재고 조회 오류: ' . $e->getMessage(), [
                'sku' => $sku
            ]);
            return null;
        }
    }

    /**
     * Redis에서 상품 재고를 감소시킵니다. (원자적 연산)
     *
     * @param string $sku 상품 SKU
     * @param int $quantity 감소시킬 양
     * @return bool 성공 여부
     */
    public function decrementStock(string $sku, int $quantity): bool
    {
        try {
            // 파이프라인을 사용하여 원자적 검사 및 감소 수행
            $result = Redis::eval(
                "local current = redis.call('get', KEYS[1])
                if not current then return false end
                if tonumber(current) < tonumber(ARGV[1]) then return false end
                return redis.call('decrby', KEYS[1], ARGV[1])",
                1,
                $this->getStockKey($sku),
                $quantity
            );

            return $result !== false;
        } catch (\Exception $e) {
            Log::error('Redis 재고 감소 오류: ' . $e->getMessage(), [
                'sku' => $sku,
                'quantity' => $quantity
            ]);
            return false;
        }
    }

    /**
     * Redis에서 상품 재고를 증가시킵니다. (원자적 연산)
     *
     * @param string $sku 상품 SKU
     * @param int $quantity 증가시킬 양
     * @return bool 성공 여부
     */
    public function incrementStock(string $sku, int $quantity): bool
    {
        try {
            Redis::incrby($this->getStockKey($sku), $quantity);
            return true;
        } catch (\Exception $e) {
            Log::error('Redis 재고 증가 오류: ' . $e->getMessage(), [
                'sku' => $sku,
                'quantity' => $quantity
            ]);
            return false;
        }
    }

    /**
     * 분산 락을 획득합니다.
     *
     * @param string $sku 상품 SKU
     * @param int $ttl 락 유지 시간 (초)
     * @return bool 락 획득 성공 여부
     */
    public function acquireLock(string $sku, int $ttl = 10): bool
    {
        $lockKey = $this->getLockKey($sku);
        $lockValue = uniqid(); // 고유 식별자 생성

        // NX 옵션: 키가 존재하지 않을 때만 설정
        // EX 옵션: 만료 시간 설정 (초 단위)
        $result = Redis::set($lockKey, $lockValue, 'EX', $ttl, 'NX');

        if ($result === true || $result === 'OK') {
            // 락 값을 세션에 저장 (락 해제 시 검증용)
            Session::put('lock_' . $sku, $lockValue);
            return true;
        }

        return false;
    }

    /**
     * 분산 락을 해제합니다.
     *
     * @param string $sku 상품 SKU
     * @return bool 락 해제 성공 여부
     */
    public function releaseLock(string $sku): bool
    {
        $lockKey = $this->getLockKey($sku);
        $lockValue = Session::get('lock_' . $sku);

        // 락 값이 없으면 해제 실패
        if (!$lockValue) {
            return false;
        }

        // Lua 스크립트를 사용하여 원자적으로 값 검증 후 삭제
        $result = Redis::eval(
            "if redis.call('get', KEYS[1]) == ARGV[1] then
                return redis.call('del', KEYS[1])
            else
                return 0
            end",
            1,
            $lockKey,
            $lockValue
        );

        // 락 값 세션에서 제거
        Session::forget('lock_' . $sku);

        return $result === 1;
    }

    /**
     * 재고 키를 생성합니다.
     *
     * @param string $sku 상품 SKU
     * @return string Redis 키
     */
    private function getStockKey(string $sku): string
    {
        return self::STOCK_PREFIX . $sku;
    }

    /**
     * 락 키를 생성합니다.
     *
     * @param string $sku 상품 SKU
     * @return string Redis 키
     */
    private function getLockKey(string $sku): string
    {
        return self::LOCK_PREFIX . $sku;
    }
}
