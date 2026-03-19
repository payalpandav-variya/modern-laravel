<?php

use App\Enums\ApiRoutes;
use App\Http\Controllers\CustomersController;
use App\Http\Controllers\GatewaysController;
use App\Http\Controllers\MerchantIdentitiesController;
use App\Http\Controllers\MerchantsController;
use App\Http\Controllers\PaymentMethodsController;
use App\Http\Controllers\TransactionsController;
use App\Http\Controllers\UsersController;
use Illuminate\Support\Facades\Route;

Route::pattern('merchant', '[A-Za-z0-9]+');
Route::pattern('customer', '[A-Za-z0-9]+');
Route::pattern('gateway', '[A-Za-z0-9]+');
Route::pattern('payment_method', '[A-Za-z0-9]+');
Route::pattern('transaction', '[A-Za-z0-9]+');

Route::get('/v1/health', function () {
    return response()->json(['status' => 'healthy']);
})->name(ApiRoutes::HEALTH);

Route::get('/v1/user', [UsersController::class, 'index'])
    ->name(ApiRoutes::USER)
    ->middleware('auth:sanctum');

Route::post('/v1/users', [UsersController::class, 'create'])
    ->name(ApiRoutes::USERS)
    ->middleware('auth:sanctum', 'ability:user.create');

Route::post('/v1/merchants', [MerchantsController::class, 'create'])
    ->middleware('auth:sanctum', 'ability:merchant.create')
    ->name(ApiRoutes::CREATE_MERCHANT);

Route::get('/v1/merchants', [MerchantsController::class, 'index'])
    ->middleware('auth:sanctum', 'ability:merchant.list')
    ->name(ApiRoutes::LIST_MERCHANTS);

Route::post('/v1/merchants/users', [MerchantIdentitiesController::class, 'create'])
    ->middleware('auth:sanctum', 'ability:merchant.users.create')
    ->name(ApiRoutes::MERCHANT_USERS);

Route::post('/v1/merchants/{merchant}/customers', [CustomersController::class, 'create'])
    ->middleware('auth:sanctum', 'ability:customer.create')
    ->name(ApiRoutes::CREATE_CUSTOMER);

Route::get('/v1/merchants/{merchant}/customers', [CustomersController::class, 'index'])
    ->middleware('auth:sanctum', 'ability:customer.list')
    ->name(ApiRoutes::LIST_CUSTOMERS);

Route::get('/v1/merchants/{merchant}/customers/{customer}', [CustomersController::class, 'show'])
    ->middleware('auth:sanctum', 'ability:customer.show')
    ->name(ApiRoutes::SHOW_CUSTOMER);

Route::get('/v1/merchants/{merchant}', [MerchantsController::class, 'show'])
    ->middleware('auth:sanctum', 'ability:merchant.list')
    ->name(ApiRoutes::SHOW_MERCHANT);

Route::patch('/v1/merchants/{merchant}', [MerchantsController::class, 'update'])
    ->middleware('auth:sanctum', 'ability:merchant.update')
    ->name(ApiRoutes::UPDATE_MERCHANT);

Route::get('/v1/merchants/{merchant}/gateways', [GatewaysController::class, 'index'])
    ->middleware('auth:sanctum', 'ability:gateway.list')
    ->name(ApiRoutes::LIST_GATEWAYS);

Route::post('/v1/merchants/{merchant}/gateways', [GatewaysController::class, 'create'])
    ->middleware('auth:sanctum', 'ability:gateway.create')
    ->name(ApiRoutes::CREATE_GATEWAY);

Route::get('/v1/merchants/{merchant}/gateways/{gateway}', [GatewaysController::class, 'show'])
    ->middleware('auth:sanctum', 'ability:gateway.list')
    ->name(ApiRoutes::SHOW_GATEWAY);

Route::delete('/v1/merchants/{merchant}/gateways/{gateway}', [GatewaysController::class, 'delete'])
    ->middleware('auth:sanctum', 'ability:gateway.delete')
    ->name(ApiRoutes::DELETE_GATEWAY);

Route::patch('/v1/merchants/{merchant}/gateways/{gateway}', [GatewaysController::class, 'update'])
    ->middleware('auth:sanctum', 'ability:gateway.update')
    ->name(ApiRoutes::UPDATE_GATEWAY);

Route::post('/v1/merchants/{merchant}/customers/{customer}/payment_methods', [PaymentMethodsController::class, 'create'])
    ->middleware('auth:sanctum', 'ability:payment_method.create')
    ->name(ApiRoutes::CREATE_PAYMENT_METHOD);

Route::post('/v1/merchants/{merchant}/customers/{customer}/transactions', [TransactionsController::class, 'create'])
    ->middleware('auth:sanctum', 'ability:transaction.create')
    ->name(ApiRoutes::CREATE_TRANSACTION);

Route::get('/v1/merchants/{merchant}/customers/{customer}/payment_methods', [PaymentMethodsController::class, 'index'])
    ->middleware('auth:sanctum', 'ability:payment_method.list')
    ->name(ApiRoutes::LIST_PAYMENT_METHODS);

Route::get('/v1/merchants/{merchant}/customers/{customer}/payment_methods/{payment_method}', [PaymentMethodsController::class, 'show'])
    ->middleware('auth:sanctum', 'ability:payment_method.show')
    ->name(ApiRoutes::SHOW_PAYMENT_METHOD);

Route::delete('/v1/merchants/{merchant}/customers/{customer}/payment_methods/{payment_method}', [PaymentMethodsController::class, 'delete'])
    ->middleware('auth:sanctum', 'ability:payment_method.delete')
    ->name(ApiRoutes::DELETE_PAYMENT_METHOD);

Route::get('/v1/merchants/{merchant}/customers/{customer}/transactions/{transaction}', [TransactionsController::class, 'show'])
    ->middleware('auth:sanctum', 'ability:transaction.show')
    ->name(ApiRoutes::SHOW_TRANSACTION);

Route::get('/v1/merchants/{merchant}/transactions', [TransactionsController::class, 'index'])
    ->middleware('auth:sanctum', 'ability:transaction.list')
    ->name(ApiRoutes::LIST_TRANSACTIONS);
