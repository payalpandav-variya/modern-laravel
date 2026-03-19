<?php

namespace App\Http\Controllers;

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Exceptions\TransactionRejectedException;
use App\Http\Requests\PaymentMethodRequest;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\TransactionState;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpStatus;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Controller for handling transaction-related operations.
 */
class TransactionsController extends Controller
{
    /**
     * List transactions for a merchant.
     *
     * Retrieves a paginated list of transactions for a given merchant. Supports:
     * - Pagination (page, size)
     * - Filtering by date range (created_from, created_to)
     * - Filtering by latest transaction state (state)
     *
     * Only the latest state is used for filtering.
     *
     * @param  Request  $request  The HTTP request containing query parameters.
     * @param  Merchant  $merchant  The merchant whose transactions are being queried.
     * @return JsonResponse Paginated list of transactions.
     */
    public function index(Request $request, Merchant $merchant): JsonResponse
    {
        $request->validate([
            'page' => ['integer', 'min:1'],
            'size' => ['integer', 'min:1', 'max:100'],
            'created_from' => ['nullable',  'date'],
            'created_to' => ['nullable',  'date'],
            'state' => [
                'nullable', 'string',
                function ($attribute, $value, $fail) {
                    $states = array_map('trim', explode(',', $value));
                    $validStates = array_column(TransactionStatus::cases(), 'value');

                    $invalid = array_diff($states, $validStates);
                    if (! empty($invalid)) {
                        $fail('Invalid state provided. Supported states: '.implode(', ', $validStates));
                    }
                },
            ],
        ]);

        $query = Transaction::query()
            ->where('merchant_id', $merchant->id)
            ->with('latestTransactionState')
            ->orderByDesc('created_at');

        if ($request->filled('state')) {
            $states = array_map('trim', explode(',', $request->input('state')));

            $query->whereHas('latestTransactionState', function ($q) use ($states) {
                $q->whereIn('state', $states);
            });
        }

        if ($request->filled('created_from')) {
            $query->where('created_at', '>=', Carbon::parse($request->created_from));
        }

        $createdTo = $request->filled('created_to')
            ? Carbon::parse($request->created_to)
            : now()->endOfDay();

        $query->where('created_at', '<=', $createdTo);

        return response()->json($query->paginate($request->input('size', 50)));
    }

    /**
     * Creates a new transaction between a given merchant and customer
     * through the merchant's active gateway.
     *
     * During this function a transaction can transition through a few states.
     *
     * On the happy path a transaction will first be stored in a pending state,
     * and upon response another pending state update will be applied with any
     * pertinent information such as a raw transaction response from a third party gateway.
     *
     * In an error situation the transaction will first be stored in a pending state
     * and then transition to either a declined or error state.
     *
     *
     * @param  Merchant  $merchant  The merchant for whom the transaction is being created.
     * @param  Customer  $customer  The customer associated with the transaction.
     * @return JsonResponse The response containing the created transaction.
     *
     * @throws TransactionRejectedException If the transaction is rejected by the gateway.
     */
    public function create(Request $request, Merchant $merchant, Customer $customer): JsonResponse
    {
        $validated = [
            ...$request->validate([
                'amount' => 'required|integer|min:1',
                'transaction_type' => [
                    'required',
                    Rule::in(TransactionType::values()),
                ],
                'payment_method' => 'required|array',
                ...new PaymentMethodRequest()->rules('payment_method.'),
            ]),
        ];

        Log::info('Creating transaction', $validated);

        $gateway = $merchant->activeGateway();

        if (isset($validated['payment_method']['id'])) {
            $paymentMethod = PaymentMethod::where('id', $validated['payment_method']['id'])
                ->where('customer_id', $customer->id)
                ->first();

            abort_unless($paymentMethod, 404, 'Payment method not found or not linked to this customer.');
        } else {
            $paymentMethod = PaymentMethod::create([
                ...$validated['payment_method'],
                'gateway_id' => $gateway->id,
            ]);
        }

        $transaction = Transaction::create([
            ...$validated,
            'merchant_id' => $merchant->id,
            'customer_id' => $customer->id,
            'gateway_id' => $gateway->id,
            'payment_method_id' => $paymentMethod->id,
        ]);
        $transaction->makeHidden('customer_id');

        $transaction->transactionStates()->save(TransactionState::pending());

        try {
            $result = $gateway->adapter()->transact($transaction);
            $transaction->transactionStates()->save(TransactionState::pending($result));
        } catch (TransactionRejectedException $e) {
            $transaction
                ->transactionStates()
                ->save(TransactionState::errorOrDecline($e));
            throw $e;
        }

        Log::info('Transaction created.', [
            'transaction' => $transaction->toArray(),
        ]);

        return response()->json([
            'data' => $transaction,
        ], HttpStatus::HTTP_ACCEPTED);
    }

    /**
     * Retrieves a single transaction by its ID for a given merchant and customer.
     *
     * This endpoint enforces ownership validation through route model binding:
     * - The authenticated user must have access to the specified merchant.
     * - The customer must belong to that merchant.
     * - The transaction must belong to that customer and merchant.
     *
     * @param  Merchant  $merchant  The merchant associated with the transaction.
     * @param  Customer  $customer  The customer who owns the transaction.
     * @param  Transaction  $transaction  The transaction instance being retrieved.
     * @return JsonResponse Returns a JSON response containing the transaction data.
     */
    public function show(Merchant $merchant, Customer $customer, Transaction $transaction): JsonResponse
    {
        $transaction->makeHidden('customer_id');

        return response()->json(['data' => $transaction]);
    }
}
