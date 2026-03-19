<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Represents the pivot association between Identities and Merchants.
 *
 * @property string $user_id The ULID of the associated User.
 * @property string $merchant_id The ULID of the associated Merchant.
 */
class MerchantUser extends Pivot
{
    use HasUlids;

    /**
     * The attributes that are mass assignable.
     *
     * Attributes:
     *   - `user_id` (string): The unique identifier of the user being associated with the merchant.
     *   - `merchant_id` (string): The unique identifier of the merchant entity.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'merchant_id',
    ];
}
