<?php

namespace App\Models;

use App\Enums\Currencies;
use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Model representing a financial transaction.
 *
 * A transaction is at the heart of the APGM system, it is the purpose of everything else.
 *
 * A transaction represents a single movement of funds between a customer and a merchant, facilitated by a payment gateway;
 * the direction is not necessarily always from customer to merchant (debit), it can also be from merchant to customer (credit).
 *
 * @property string $merchant_id The ID of the merchant associated with the transaction.
 * @property string $customer_id The ID of the customer associated with the transaction.
 * @property string $gateway_id The ID of the gateway used for the transaction.
 * @property string $payment_method_id The ID of the payment method used for the transaction.
 * @property int $amount The amount of the transaction.
 * @property TransactionType $transaction_type The type of the transaction (e.g., credit, debit).
 * @property string $currency The currency of the transaction.
 * @property-read TransactionState|null $transaction_state The latest state of the transaction.
 * @property-read float $check_amount The amount converted from cents to dollars for gateway transactions
 */
class Transaction extends Model
{
    use HasFactory, HasUlids;

    protected $attributes = [
        'currency' => Currencies::USD->value,
    ];

    protected $appends = [
        'transaction_state',
    ];

    protected $fillable = [
        'merchant_id',
        'customer_id',
        'gateway_id',
        'payment_method_id',
        'amount',
        'transaction_type',
        'transaction_states',
        'currency',
        'chargeback_transaction_id',
        'original_transaction_id',
    ];

    protected $casts = [
        'transaction_type' => TransactionType::class,
        'amount' => 'integer',
    ];

    protected $hidden = [
        'merchant_id',
        'gateway_id',
        'payment_method_id',
        'transactionStates',
        'gateway',
        'customer',
        'latestTransactionState',
    ];

    /**
     * Get the customer side of the transaction.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the merchant side of the transaction.
     */
    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    /**
     * Get the gateway used for attempting to proceess transaction.
     */
    public function gateway(): BelongsTo
    {
        return $this->belongsTo(Gateway::class);
    }

    /**
     * Get the payment method used for the transaction.
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * Get all the states the transaction has passed through.
     */
    public function transactionStates(): HasMany
    {
        return $this->hasMany(TransactionState::class);
    }

    /**
     * Latest transaction state relationship.
     *
     * Orders by date (max) first, then by id as tiebreaker.
     * This ensures out-of-order updates are handled correctly:
     * if a return dated 24th arrives before a settlement dated 23rd,
     * the return (24th) is still shown as the current state.
     */
    public function latestTransactionState(): HasOne
    {
        return $this->hasOne(TransactionState::class)->ofMany([
            'date' => 'max',
            'id' => 'max',
        ]);
    }

    /**
     * Accessor to append latest state as 'transaction_state' in JSON.
     */
    protected function transactionState(): Attribute
    {
        return new Attribute(
            get: fn () => $this->latestTransactionState
        );
    }

    /**
     * Get the check amount in standard currency format.
     *
     * This accessor converts the stored amount (in cents) to dollars
     * by dividing it by 100. It ensures that any operation or display
     * using `check_amount` returns a float representing the actual
     * monetary value.
     *
     * @return float The amount converted from cents to dollars.
     */
    public function getCheckAmountAttribute(): float
    {
        return $this->amount / 100;
    }

    /**
     * Get the chargeback transaction for this transaction.
     */
    public function chargebackTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'chargeback_transaction_id');
    }

    /**
     * Get the original transaction that this chargeback is for.
     */
    public function originalTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'original_transaction_id');
    }
}
