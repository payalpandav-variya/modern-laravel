<?php

namespace App\Exceptions;

use App\Enums\TransactionErrorReasons;
use App\Models\Transaction;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exception thrown when a transaction is rejected.
 *
 * @property array $transaction The transaction data that was rejected.
 * @property array $err The error details associated with the rejection.
 * @property TransactionErrorReasons $reason The reason for the rejection.
 * @property string $message The exception message.
 */
class TransactionRejectedException extends Exception
{
    /**
     * The transaction data that was rejected.
     */
    public Transaction $transaction;

    /**
     * The error details associated with the rejection.
     */
    public array $err;

    /**
     * The reason for the rejection.
     */
    public TransactionErrorReasons $reason;

    /**
     * Constructs a TransactionRejectedException.
     *
     * @param  array  $transaction  The transaction data that was rejected.
     * @param  array  $err  The error details associated with the rejection.
     * @param  TransactionErrorReasons  $reason  The reason for the rejection.
     * @param  string  $message  The exception message.
     */
    public function __construct(Transaction $transaction, array $err, TransactionErrorReasons $reason, string $message)
    {
        parent::__construct($message);
        $this->transaction = $transaction;
        $this->reason = $reason;
        $this->err = $err;
    }

    /**
     * Provides context information about the exception, including the transaction data and error details.
     *
     * @return array The context information.
     */
    public function context(): array
    {
        return [
            'transaction' => $this->transaction,
            'err' => $this->err,
        ];
    }

    /**
     * Logs the exception details at different levels based on the reason for rejection:
     * - Warning for declined transactions.
     * - Error for HTTP errors.
     * - Critical for other reasons.
     *
     * Includes the transaction data and error details in the log context.
     */
    public function report(): void
    {
        if ($this->reason === TransactionErrorReasons::Declined) {
            Log::warning($this->getMessage());
        } elseif ($this->reason === TransactionErrorReasons::HttpError) {
            Log::error($this->getMessage());
        } else {
            Log::critical($this->getMessage());
        }
    }

    /**
     * Renders the exception into an HTTP response with the created status (the transaction
     * was created but not accepted).
     *
     * @return \Illuminate\Http\JsonResponse The JSON response containing the transaction data.
     */
    public function render(): JsonResponse
    {
        return response()->json(['data' => $this->transaction], status: Response::HTTP_CREATED);
    }
}
