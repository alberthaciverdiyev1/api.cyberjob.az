<?php

use Illuminate\Http\Request;


    Route::get('review/{product_id}', [\Modules\Product\Http\Controllers\ReviewController::class,'list'])->name('review.list');
Route::prefix('review')->middleware('auth:sanctum')->controller(\Modules\Product\Http\Controllers\ReviewController::class)->group(function () {
    Route::post('/', 'add')->name('review.add');
    Route::delete('/{id}', 'delete')->name('review.delete');
    Route::delete('/admin/{id}', 'deleteByAdmin')->name('review.deleteByAdmin');
});

