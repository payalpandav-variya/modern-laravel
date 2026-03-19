<?php

namespace App\Models;

use App\Enums\PaylianceSourceType;
use App\Enums\TransactionErrorReasons;
use App\Enums\TransactionStatus;
use App\Exceptions\TransactionRejectedException;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Model representing the state of a transaction e.g. pending, declined, error.
 *
 * @property TransactionStatus|null $state The current state of the transaction.
 * @property string|null $message A message associated with the transaction state.
 * @property array|null $raw Raw data associated with the transaction state.
 * @property bool $visible Indicates whether the transaction state is visible to api clients.
 */
class TransactionState extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $attributes = [
        'state' => null,
        'message' => null,
        'raw' => null,
        'visible' => true,
    ];

    /**
     * The attributes that should be cast to native types.
     * - state: Cast to TransactionStatus enum.
     * - raw: Cast to array.
     */
    protected $casts = [
        'state' => TransactionStatus::class,
        'raw' => 'array',
        'date' => 'datetime',
    ];

    /**
     * The attributes that are mass assignable.
     * - transaction_id: The ID of the associated transaction.
     * - state: The current state of the transaction.
     * - message: A message associated with the transaction state.
     * - raw: Raw data associated with the transaction state.
     */
    protected $fillable = [
        'transaction_id',
        'state',
        'message',
        'raw',
        'date',
        'hash',
    ];

    /**
     * The attributes that should be hidden for arrays/responses.
     * - id: The unique identifier of the transaction state.
     * - created_at: The timestamp when the transaction state was created.
     * - updated_at: The timestamp when the transaction state was last updated.
     * - deleted_at: The timestamp when the transaction state was deleted.
     * - transaction_id: The ID of the associated transaction.
     * - raw: Raw data associated with the transaction state.
     * - visible: Indicates whether the transaction state is visible to api clients.
     */
    protected $hidden = [
        'id',
        'created_at',
        'updated_at',
        'deleted_at',
        'transaction_id',
        'raw',
        'visible',
        'hash',
    ];

    /**
     * Create a standard pending TransactionState Model
     * with an optional raw property.
     *
     * @param  $raw  An optional array of properties such as a response from
     *              a third party gateway that we want to store.
     * @return TransactionState A pending TransactionState.
     */
    public static function pending($raw = []): TransactionState
    {
        return new TransactionState([
            'state' => TransactionStatus::Pending,
            'message' => 'Pending processing',
            'raw' => $raw,
            'date' => now(),
        ]);
    }

    /**
     * Create a TransactionState Model representing an error or decline
     * based on the provided TransactionRejectedException.
     *
     * If the reason is Declined, the state will be Declined; otherwise, it will be Error.
     *
     * @param  TransactionRejectedException  $e  The exception containing error details.
     * @return TransactionState A TransactionState representing the error or decline.
     */
    public static function errorOrDecline(TransactionRejectedException $e)
    {
        return new TransactionState([
            'state' => $e->reason === TransactionErrorReasons::Declined
                ? TransactionStatus::Declined
                : TransactionStatus::Error,
            'message' => $e->reason === TransactionErrorReasons::Declined ||
            $e->reason === TransactionErrorReasons::Error ? $e->getMessage() : 'Unknown error',
            'raw' => $e->err,
            'date' => now(),
        ]);
    }

    /**
     * Generate a hash from raw Payliance data for deduplication.
     *
     * The hash is based on key fields that uniquely identify an update:
     * transaction ID, source, date, and status (for returns).
     */
    public static function hashFromRaw(array $raw, PaylianceSourceType $source): string
    {
        $key = $source->value;
        $key .= $raw['UniqueTranId'] ?? '';
        $key .= $raw['SettleDate'] ?? $raw['DateReturned'] ?? '';
        $key .= $raw['TranStatus'] ?? '';

        return hash('sha256', $key);
    }
}
