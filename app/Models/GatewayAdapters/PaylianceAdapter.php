<?php

namespace App\Models\GatewayAdapters;

use App\Enums\CustomerType;
use App\Enums\PaylianceBankAccountTypes;
use App\Enums\SecCodes;
use App\Enums\TransactionErrorReasons;
use App\Exceptions\PaylianceTransactionStatusException;
use App\Exceptions\TransactionRejectedException;
use App\Models\Gateway;
use App\Models\Transaction;
use Carbon\Carbon;
use Error;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Adapter for interacting with the Payliance payment gateway.
 *
 * @see https://sandbox.api.payliance.com/index.html
 */
class PaylianceAdapter
{
    private const INVALID_RESPONSE = -1;

    private const VALIDATED = 1;

    private $api_url;

    private $api_key;

    private $error_codes;

    private $gateway;

    /**
     * Constructor to initialize the PaylianceAdapter with API URL and key.
     *
     * @param  Gateway  $gateway  The Gateway the adapter represents.
     * @param  string  $api_url  The base URL for the Payliance API.
     * @return void
     *
     * @throws Error if the $api_url is not a valid url.
     * @throws Error if the $credentials array doesn't contain an api_key property.
     */
    public function __construct(Gateway $gateway, string $api_url)
    {
        if (! filter_var($api_url, FILTER_VALIDATE_URL)) {
            throw new Error("The Payliance Adapter expects a valid URL but got {$api_url}.");
        }

        if (! array_key_exists('api_key', $gateway->credentials)) {
            throw new Error('The Payliance Adapter expects a credentials object with an api_key property.');
        }

        $this->gateway = $gateway;
        $this->api_url = $api_url;
        $this->api_key = $gateway->credentials['api_key'];
        $this->error_codes = Storage::json('payliance-declines.json');
    }

    /**
     * Process a transaction through the Payliance gateway.
     *
     * Calls the appropriate Payliance API endpoint based on the transaction type
     * and handles the response, throwing exceptions for errors or declines.
     *
     * @param  Transaction  $transaction  The transaction to be processed.
     * @return array The validated transaction response from Payliance.
     *
     * @throws TransactionRejectedException If the transaction is declined or an error occurs.
     */
    public function transact(Transaction $transaction): array
    {
        $response = null;
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$this->api_key,
            ])->post($this->api_url.'/api/v1/echeck/'.$transaction->transaction_type->value, [
                'UniqueTranId' => $transaction->id,
                'Routing' => $transaction->paymentMethod->routing_number,
                'AccountNumber' => $transaction->paymentMethod->account_number,
                'CheckAmount' => $transaction->check_amount,
                'SecCode' => $transaction->customer->type == CustomerType::Business->value ? SecCodes::CCD->value : SecCodes::PPD->value,
                'AccountType' => PaylianceBankAccountTypes::forTransaction($transaction)->value,
                'FirstName' => $transaction->customer->first_name,
                'LastName' => $transaction->customer->last_name,
                'CompanyName' => $transaction->customer->business_name,
            ]);
        } catch (ConnectionException $ex) {
            throw new TransactionRejectedException(
                $transaction,
                ['code' => $ex->getCode(), 'message' => $ex->getMessage()],
                TransactionErrorReasons::NetworkError,
                'There was a network error whilst attempting to validate the transaction.'
            );
        }

        if ($response->ok()) {
            $paylianceTransaction = $response->json();
            $validationCode = data_get($paylianceTransaction, 'ValidationCode', self::INVALID_RESPONSE);
            if ($validationCode !== self::VALIDATED) {
                $err = data_get(
                    $this->error_codes,
                    $validationCode,
                    ['status' => 'error', 'reason' => 'Unknown error']
                );

                throw new TransactionRejectedException(
                    $transaction,
                    $paylianceTransaction,
                    TransactionErrorReasons::from($err['status']),
                    $err['reason']
                );
            }

            return $paylianceTransaction;
        } else {
            throw new TransactionRejectedException(
                $transaction,
                [
                    'status_code' => $response->status(),
                    'body' => $response->body(),
                ],
                TransactionErrorReasons::HttpError,
                'There was an HTTP error whilst attempting to validate the transaction.'
            );
        }
    }

    /**
     * Exhaustively query a paginated Payliance API endpoint.
     *
     * Fetches all pages of results from the given endpoint, accumulating data
     * until no more pages are available.
     *
     * @param  string  $endpoint  The API endpoint path (e.g., '/api/v1/echeck/querysettlements').
     * @param  string  $dataKey  The key in the response containing the data array (e.g., 'Settlements').
     * @param  array  $queryParams  Additional query parameters to send with each request.
     * @return array The accumulated results from all pages.
     *
     * @throws PaylianceTransactionStatusException If the HTTP request fails or API returns unsuccessful.
     */
    private function exhaustQueryApi(string $endpoint, string $dataKey, array $queryParams = []): array
    {
        $pageId = 'PAGED';
        $results = [];

        while ($pageId) {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$this->api_key,
            ])->post($this->api_url.$endpoint, array_merge($queryParams, ['pageId' => $pageId]));

            if (! $response->ok()) {
                throw new PaylianceTransactionStatusException($this->gateway, $response, 'Failed to fetch data from Payliance at url: '.$this->api_url.' endpoint: '.$endpoint.', pageId: '.$pageId);
            }

            $json = $response->json();

            if (! $json['successful']) {
                $errorMessage = $json['message'] ?? 'Payliance API returned unsuccessful response';
                throw new PaylianceTransactionStatusException(
                    $this->gateway,
                    $response,
                    $errorMessage
                );
            }

            $results = array_merge($results, $json[$dataKey]);
            $pageId = $json['PageId'] ?? null;
        }

        return $results;
    }

    /**
     * Fetches settlement and return updates from Payliance via the
     * querysettlements and queryreturns endpoints.
     *
     * @see https://sandbox.api.payliance.com/index.html
     *
     * @param  Carbon|null  $windowStart  Start of the time window (defaults to start of today)
     * @param  Carbon|null  $windowEnd  End of the time window (defaults to end of today)
     * @return array{settlements: array, returns: array} Settlements and returns keyed by source type.
     *
     * @throws PaylianceTransactionStatusException if there is an error fetching data from Payliance.
     */
    public function updates(?Carbon $windowStart = null, ?Carbon $windowEnd = null): array
    {
        $startOfDay = ($windowStart ?? Carbon::today()->startOfDay())->toISOString();
        $endOfDay = ($windowEnd ?? Carbon::today()->endOfDay())->toISOString();

        $settlements = $this->exhaustQueryApi('/api/v1/echeck/querysettlements', 'Settlements', [
            'Start' => $startOfDay,
            'End' => $endOfDay,
            'ExcludeReturnedItems' => 'false',
        ]);

        $returns = $this->exhaustQueryApi('/api/v1/echeck/queryreturns', 'Returns', [
            'Start' => $startOfDay,
            'End' => $endOfDay,
        ]);

        return [
            'settlements' => $settlements,
            'returns' => $returns,
        ];
    }
}
