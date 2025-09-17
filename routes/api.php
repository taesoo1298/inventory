<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\StockController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// 재고 관리 API 라우트
Route::prefix('v1/stock')->group(function () {
    // 재고 조회
    Route::get('/check', [StockController::class, 'checkStock']);
    Route::get('/get', [StockController::class, 'getStock']);

    // 재고 증감 (인증 필요)
    // Route::middleware('auth:sanctum')->group(function () {
        Route::post('/decrement', [StockController::class, 'decrementStock']);
        Route::post('/increment', [StockController::class, 'incrementStock']);
        Route::post('/sync', [StockController::class, 'syncStockCache']);
    // });
});
