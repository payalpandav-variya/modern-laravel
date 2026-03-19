<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Represents a Customer entity with business, individual, and address information.
 *
 * @property string $id The ULID identifier of the customer.
 * @property string $merchant_id The merchant this customer belongs to.
 * @property string $type The customer type (business or individual).
 * @property string|null $business_name The business name (for business customers).
 * @property string|null $first_name The first name (for individual customers).
 * @property string|null $last_name The last name (for individual customers).
 * @property string $email The customer's email address.
 * @property string|null $street_1 Street address line 1.
 * @property string|null $street_2 Street address line 2.
 * @property string|null $city City.
 * @property string|null $state_province State or province.
 * @property string|null $country Country.
 * @property string|null $postal_code Postal or ZIP code.
 * @property string|null $phone The customer's phone number.
 * @property string|null $created_by The user who created the record.
 * @property string|null $updated_by The user who last updated the record.
 * @property string|null $deleted_by The user who deleted the record (if soft deleted).
 * @property Carbon $created_at Timestamp of creation.
 * @property Carbon $updated_at Timestamp of last update.
 * @property Carbon|null $deleted_at Timestamp of soft deletion (if deleted).
 */
class Customer extends Model
{
    use HasFactory, HasUlids;

    /**
     * The attributes that are mass assignable.
     *
     * Attributes:
     *   - `type` (string): The customer type (business or individual).
     *   - `business_name` (string|null): The business name (for business customers).
     *   - `first_name` (string|null): The first name (for individual customers).
     *   - `last_name` (string|null): The last name (for individual customers).
     *   - `email` (string): The customer's email address.
     *   - `phone` (string|null): The customer's phone number.
     *   - `street_1` (string|null): Street address line 1.
     *   - `street_2` (string|null): Street address line 2.
     *   - `city` (string|null): City.
     *   - `state_province` (string|null): State or province.
     *   - `country` (string|null): Country.
     *   - `postal_code` (string|null): Postal or ZIP code.
     *
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'business_name',
        'street_1',
        'street_2',
        'city',
        'state_province',
        'country',
        'postal_code',
        'phone',
        'email',
        'first_name',
        'last_name',
    ];

    /**
     * Get the merchant this customer belongs to.
     *
     * This defines an inverse one-to-many relationship where a
     * customer belongs to a single merchant.
     *
     * @return BelongsTo<Merchant> A Laravel BelongsTo relationship
     *                             instance representing the link to the merchant.
     */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /**
     * Get the payment methods associated with this customer.
     *
     * This defines a one-to-many relationship where a customer
     * can have multiple payment methods.
     *
     * @return HasMany<PaymentMethod> A Laravel HasMany relationship instance
     *                                representing the link between customer and payment methods.
     */
    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class);
    }

    /**
     * Get the transactions associated with this customer.
     *
     * This defines a one-to-many relationship where a customer
     * can have multiple transactions.
     *
     * @return HasMany<Transaction> A Laravel HasMany relationship instance
     *                              representing the link between customer and transactions.
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
