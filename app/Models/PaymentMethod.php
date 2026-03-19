<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Represents a Payment Method used to move money for a customer via a gateway.
 *
 * A Payment Method contains the minimum information required to process a transaction.
 * Sensitive fields (account number, routing number) are encrypted and never exposed in API responses.
 *
 * @property string $id The ULID identifier of the payment method (used as token).
 * @property string $merchant_id The merchant this payment method belongs to.
 * @property string $customer_id The customer associated with this payment method.
 * @property string $payment_type The type of payment (e.g., 'ach', 'eft').
 * @property string $account_type The account type ('checking' or 'savings').
 * @property string $account_number The raw account number (encrypted, never exposed).
 * @property string $routing_number The routing number (encrypted, never exposed; for ACH).
 * @property string $account_last4 Masked account number, e.g., '*1234'.
 * @property Carbon $created_at Timestamp of creation.
 * @property Carbon $updated_at Timestamp of last update.
 * @property-read Customer $customer The customer this payment method belongs to.
 * @property-read Merchant $merchant The merchant this payment method belongs to.
 */
class PaymentMethod extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    /**
     * Primary key type is string (ULID).
     *
     * @var string
     */
    protected $keyType = 'string';

    /**
     * The primary key is not auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The attributes that are mass assignable.
     *
     * Attributes:
     *   - `merchant_id` (string): The merchant this payment method belongs to.
     *   - `customer_id` (string): The customer associated with this payment method.
     *   - `payment_type` (string): The type of payment (e.g., 'ach').
     *   - `account_type` (string): The account type ('checking' or 'savings').
     *   - `account_number` (string): The raw account number (encrypted, never exposed in API).
     *   - `routing_number` (string|null): The routing number (encrypted, never exposed in API).
     *   - `account_last4` (string): Masked account number, e.g., '*1234'.
     *
     * @var list<string>
     */
    protected $fillable = [
        'merchant_id',
        'customer_id',
        'payment_type',
        'account_type',
        'account_number',
        'routing_number',
        'account_last4',
    ];

    /**
     * Attributes that should be hidden in API responses.
     *
     * These fields contain sensitive information that should never be exposed via API responses.
     *
     * Attributes:
     *   - `account_number` (string): The full account number; sensitive and encrypted. Never returned in API responses.
     *   - `routing_number` (string|null): The routing number; sensitive and encrypted. Never returned in API responses.
     *
     * @var list<string>
     */
    protected $hidden = [
        'account_number',
        'routing_number',
        'merchant_id',
        'customer_id',
        'deleted_at',
    ];

    /**
     * Attribute casting.
     *
     * These fields are automatically cast when the model is saved or retrieved.
     *
     * Attributes:
     *   - `account_number` (string): Automatically encrypted when saved and decrypted when retrieved.
     *   - `routing_number` (string|null): Automatically encrypted when saved and decrypted when retrieved.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'account_number' => 'encrypted',
        'routing_number' => 'encrypted',
    ];

    /**
     * Get the merchant this payment method belongs to.
     *
     * This defines an inverse one-to-many relationship where a
     * payment method belongs to a single merchant.
     *
     * @return BelongsTo<Merchant> A Laravel BelongsTo relationship
     *                             instance representing the link to the merchant.
     */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /**
     * Get the customer this payment method belongs to.
     *
     * This defines an inverse one-to-many relationship where a
     * payment method belongs to a single customer.
     *
     * @return BelongsTo<Customer> A Laravel BelongsTo relationship
     *                             instance representing the link to the customer.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the last 4 digits of the account number, masked for display.
     *
     * This accessor prepends a single asterisk ('*') to the stored last 4 digits
     * whenever the `account_last4` attribute is accessed. The raw value stored
     * in the database is unencrypted and contains only the digits (e.g., '1234').
     * The returned value will be formatted like '*1234' for API/UI display.
     *
     * @param  string|null  $value  The raw last 4 digits stored in the database.
     * @return string|null The masked last 4 digits with a '*' prefix.
     */
    public function getAccountLast4Attribute(?string $value): ?string
    {
        return $value ? '*'.$value : null;
    }

    /**
     * Gets the transactions that this payment method has been used for.
     *
     * @return HasMany<Transaction> A Laravel HasMany relationship
     *                              representing all the transactions this payment method has been
     *                              used for.
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * Model booted method.
     *
     * Laravel automatically calls this method when the model is booted.
     * Here, we attach a listener to the `creating` event to automatically
     * populate the `account_last4` attribute from `account_number`.
     *
     * This ensures that the last 4 digits are set when the model
     * is first persisted. Since account numbers are immutable in the MVP,
     * this only runs on creation.
     *
     * The `isDirty('account_number')` check is defensive: it guarantees
     * `account_last4` is updated if `account_number` is unexpectedly set.
     */
    protected static function booted(): void
    {
        // Before saving the model (on create),
        // update `account_last4` with the last 4 digits of the account number.
        static::creating(function (PaymentMethod $paymentMethod) {
            if ($paymentMethod->isDirty('account_number')) {
                $paymentMethod->account_last4 = substr($paymentMethod->account_number, -4);
            }
        });
    }
}
