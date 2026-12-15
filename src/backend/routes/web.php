<?php

use App\Http\Controllers\{AdminController,CashController,CatalogController,InventoryController,ReportController,SalesController,SessionController};
use Illuminate\Support\Facades\Route;

Route::prefix('api')->group(function () {
    Route::get('public/settings',[CatalogController::class,'settings']);
    Route::get('public/catalog',[CatalogController::class,'publicCatalog']);
    Route::get('csrf',fn () => response()->noContent());
    Route::post('login',[SessionController::class,'login'])->middleware('throttle:24,1');

    Route::middleware('store')->group(function () {
        Route::get('session',[SessionController::class,'show'])->name('session.show');
        Route::post('logout',[SessionController::class,'logout'])->name('session.logout');
        Route::post('station',[SessionController::class,'station']);
        Route::post('password',[SessionController::class,'password'])->middleware('throttle:10,1')->name('session.password');
        Route::get('options',[CatalogController::class,'options']);
        Route::get('cash',[CashController::class,'status']);
    });

    Route::middleware('store:inventory')->group(function () {
        Route::get('inventory',[InventoryController::class,'index']);
        Route::get('alerts',[ReportController::class,'alerts']);
    });
    Route::middleware('store:transfers')->group(function () {
        Route::get('transfers',[InventoryController::class,'transfers']);
        Route::get('transfer-stock',[InventoryController::class,'other']);
        Route::get('transfer-places',[InventoryController::class,'places']);
        Route::post('transfers',[InventoryController::class,'requestTransfer']);
        Route::post('transfers/{id}/{operation}',[InventoryController::class,'changeTransfer'])->whereNumber('id')->whereIn('operation',['send','receive','cancel']);
    });
    Route::middleware('store:sales')->group(function () {
        Route::get('sale-stock',[InventoryController::class,'index']);
        Route::get('sales',[SalesController::class,'index']);
        Route::post('sales',[SalesController::class,'save']);
        Route::get('sales/{id}',[SalesController::class,'detail'])->whereNumber('id');
        Route::get('customers',[SalesController::class,'customers'])->middleware('throttle:25,1');
        Route::post('documents/{id}/check',[SalesController::class,'checkDocument'])->whereNumber('id')->middleware('throttle:12,1');
    });
    Route::get('reports',[ReportController::class,'report'])->middleware('store:reports');

    Route::middleware('store:manager')->group(function () {
        Route::get('products',[CatalogController::class,'index']);
        Route::post('products',[CatalogController::class,'save']);
        Route::post('products/{id}',[CatalogController::class,'save'])->whereNumber('id');
        Route::delete('products/{id}',[CatalogController::class,'archive'])->whereNumber('id');
        Route::get('products/{id}/providers',[CatalogController::class,'associations'])->whereNumber('id');
        Route::post('inventory',[InventoryController::class,'change']);
        Route::get('movements',[InventoryController::class,'movements']);
        Route::post('cash/entry',[CashController::class,'entry']);
        Route::post('sales/{id}/reverse',[SalesController::class,'reverse'])->whereNumber('id');
        Route::get('settings',[CatalogController::class,'preferences']);
        Route::post('settings',[CatalogController::class,'customize']);
        Route::get('audit',[AdminController::class,'audit']);
        Route::get('cameras',[AdminController::class,'cameras']);
        Route::get('config/{resource}',[AdminController::class,'lookups']);
        Route::post('config/{resource}/{id?}',[AdminController::class,'saveLookup'])->whereNumber('id');
    });
    Route::middleware('store:superadmin')->group(function () {
        Route::post('cash/open',[CashController::class,'open']);
        Route::post('cash/close',[CashController::class,'close']);
        Route::get('staff',[AdminController::class,'users']);
        Route::post('staff/{id?}',[AdminController::class,'saveUser'])->whereNumber('id');
    });
});
