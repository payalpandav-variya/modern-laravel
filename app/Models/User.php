<?php

namespace App\Models;

use App\Enums\ApiKeyPermissions;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, HasUlids;

    /**
     * The permissions associated with a merchant admin user.
     */
    const PERMISSION_MERCHANT_ADMIN = [
        ApiKeyPermissions::LIST_MERCHANTS->value,
        ApiKeyPermissions::CREATE_CUSTOMER->value,
        ApiKeyPermissions::SHOW_CUSTOMER->value,
        ApiKeyPermissions::LIST_CUSTOMERS->value,
        ApiKeyPermissions::CREATE_PAYMENT_METHOD->value,
        ApiKeyPermissions::LIST_PAYMENT_METHODS->value,
        ApiKeyPermissions::CREATE_TRANSACTION->value,
        ApiKeyPermissions::UPDATE_MERCHANT->value,
        ApiKeyPermissions::SHOW_PAYMENT_METHOD->value,
        ApiKeyPermissions::DELETE_PAYMENT_METHOD->value,
        ApiKeyPermissions::SHOW_TRANSACTION->value,
        ApiKeyPermissions::LIST_TRANSACTIONS->value,
    ];

    /**
     * The permissions associated with a global super admin user.
     */
    const PERMISSION_GLOBAL_SUPER_ADMIN = [ApiKeyPermissions::ALL->value];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'role',
    ];
}
