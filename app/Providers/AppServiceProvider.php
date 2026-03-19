<?php

namespace App\Providers;

use App\Models\Merchant;
use App\Rules\AbaRoutingNumberChecksum;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // To prevent MySQL index-length errors on string columns that get indexed.
        Schema::defaultStringLength(191);

        // Custom validator for ABA routing numbers; only runs checksum if the 'valid' parameter is present and value is 9 digits
        Validator::extend('aba_check', function ($attr, $value, $params) {
            return in_array('valid', $params) && preg_match('/^\d{9}$/', $value)
                ? (new AbaRoutingNumberChecksum)->passes($attr, $value) : true;
        }, 'The :attribute failed checksum validation.');

        Route::bind('merchant', function ($value) {
            return Merchant::visibleTo(auth('sanctum')->user())->findOrFail($value);
        });

        Route::bind('customer', function ($value) {
            return request()->route('merchant')->customers()->findOrFail($value);
        });

        Route::bind('gateway', function ($value) {
            return request()->route('merchant')->gateways()->findOrFail($value);
        });

        Route::bind('payment_method', function ($value) {
            return request()->route('customer')->paymentMethods()
                ->where('merchant_id', request()->route('merchant')->id)->findOrFail($value);
        });

        Route::bind('transaction', function ($value) {
            return request()->route('customer')->transactions()->findOrFail($value);
        });
    }
}
