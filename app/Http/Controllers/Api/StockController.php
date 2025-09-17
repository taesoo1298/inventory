<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\Product;
use App\Models\Inventory;

class StockController extends Controller
{
    protected $stockService;

    /**
     * 생성자
     *
     * @param StockService $stockService
     */
    public function __construct(StockService $stockService)
    {
        $this->stockService = $stockService;
    }

    /**
     * 상품 재고 조회
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getStock(Request $request): JsonResponse
    {
        $sku = $request->input('sku');

        if (!$sku) {
            return response()->json([
                'success' => false,
                'message' => 'SKU가 필요합니다.',
            ], 400);
        }

        $product = Product::where('sku', $sku)->with('inventory')->first();

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => '상품을 찾을 수 없습니다.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'product_id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'quantity' => $product->inventory ? $product->inventory->quantity : 0,
                'reserved' => $product->inventory ? $product->inventory->reserved : 0,
                'available' => $product->inventory ? ($product->inventory->quantity - $product->inventory->reserved) : 0,
            ],
        ]);
    }

    /**
     * 재고 체크 (1차 방어선)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function checkStock(Request $request): JsonResponse
    {
        $sku = $request->input('sku');
        $quantity = $request->input('quantity', 1);

        if (!$sku) {
            return response()->json([
                'success' => false,
                'message' => 'SKU가 필요합니다.',
            ], 400);
        }

        $isAvailable = $this->stockService->checkStock($sku, $quantity);

        return response()->json([
            'success' => true,
            'data' => [
                'sku' => $sku,
                'quantity' => $quantity,
                'available' => $isAvailable,
            ],
        ]);
    }

    /**
     * 재고 감소 (모든 방어선 적용)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function decrementStock(Request $request): JsonResponse
    {
        $sku = $request->input('sku');
        $quantity = $request->input('quantity', 1);
        $orderId = $request->input('order_id');

        if (!$sku || !$orderId) {
            return response()->json([
                'success' => false,
                'message' => 'SKU와 주문 ID가 필요합니다.',
            ], 400);
        }

        $result = $this->stockService->decrementStock($sku, $quantity);

        if (!$result) {
            return response()->json([
                'success' => false,
                'message' => '재고 감소 실패. 재고가 부족하거나 다른 오류가 발생했습니다.',
                'data' => [
                    'sku' => $sku,
                    'quantity' => $quantity,
                    'order_id' => $orderId,
                ],
            ], 409); // Conflict
        }

        return response()->json([
            'success' => true,
            'message' => '재고가 성공적으로 감소되었습니다.',
            'data' => [
                'sku' => $sku,
                'quantity' => $quantity,
                'order_id' => $orderId,
            ],
        ]);
    }

    /**
     * 재고 증가 (주문 취소, 반품 등)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function incrementStock(Request $request): JsonResponse
    {
        $sku = $request->input('sku');
        $quantity = $request->input('quantity', 1);
        $orderId = $request->input('order_id');

        if (!$sku) {
            return response()->json([
                'success' => false,
                'message' => 'SKU가 필요합니다.',
            ], 400);
        }

        $result = $this->stockService->incrementStock($sku, $quantity);

        if (!$result) {
            return response()->json([
                'success' => false,
                'message' => '재고 증가 실패. 오류가 발생했습니다.',
                'data' => [
                    'sku' => $sku,
                    'quantity' => $quantity,
                    'order_id' => $orderId,
                ],
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => '재고가 성공적으로 증가되었습니다.',
            'data' => [
                'sku' => $sku,
                'quantity' => $quantity,
                'order_id' => $orderId,
            ],
        ]);
    }

    /**
     * 재고 캐시 동기화
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function syncStockCache(Request $request): JsonResponse
    {
        $sku = $request->input('sku');
        $count = $this->stockService->syncStockCache($sku);

        return response()->json([
            'success' => true,
            'message' => '재고 캐시가 동기화되었습니다.',
            'data' => [
                'synced_count' => $count,
                'sku' => $sku,
            ],
        ]);
    }
}
