<?php

namespace Tests\Fixtures\Payliance;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

/**
 * Test fixture for mocking Payliance API responses.
 *
 * Provides mock handlers that simulate the paginated Payliance API endpoints
 * for settlements, returns, and transactions queries.
 */
class PaylianceApiFixture
{
    /**
     * Create paginated API response pages from a list of items.
     *
     * @param  array  $transactions  The items to paginate.
     * @param  int  $pageSize  Number of items per page.
     * @param  string  $dataKey  The key to use for the data array in responses (e.g., 'Settlements').
     * @param  string  $prefix  Prefix for page identifiers to enable API key/date filtering.
     * @return array Array of page objects with 'page' identifier and 'data' payload.
     */
    private static function createApiPages($transactions, $pageSize, $dataKey, $prefix = '')
    {
        $pageChunks = array_chunk($transactions, $pageSize);
        $nextPageId = null;
        $currentPageId = 'PAGED';

        return collect($pageChunks)->map(function ($chunk, $index) use (&$currentPageId, &$nextPageId, $pageChunks, $dataKey, $prefix) {
            $nextPageId = $index === count($pageChunks) - 1 ? null : Str::uuid()->toString();

            $page = [
                'page' => $prefix.$currentPageId,
                'data' => [
                    'successful' => true,
                    $dataKey => $chunk,
                    'PageId' => $nextPageId,
                ],
            ];

            $currentPageId = $nextPageId;

            return $page;
        })->toArray();
    }

    /**
     * Create a mock handler for the Payliance Query Transaction API. The handler
     * will return paginated responses based on the provided transactions and page size
     * according to the pageId query parameter as per the Payliance API spec.
     *
     * @see https://sandbox.api.payliance.com/index.html
     *
     * @param  array  $apiTransactions  An array of arrays, each containing:
     *                                  - 'apiKey': The API key expected in the Authorization header.
     *                                  - 'transactions': The list of transactions to paginate through.
     *                                  - 'day' (optional): The day for which to filter transactions.
     * @param  int  $pageSize  The number of transactions per page.
     * @return callable A closure that can be used as a mock handler for HTTP requests.
     */
    public static function mockQueryTransactionsApi(array $apiTransactions, int $pageSize = 2)
    {
        $pages = [];
        collect($apiTransactions)->each(function ($apiTransaction) use (&$pages, $pageSize) {
            $apiKey = $apiTransaction['apiKey'];
            $transactions = $apiTransaction['transactions'];
            $day = $apiTransaction['day'] ?? Carbon::today();

            $prefix = 'POST'.$apiKey.$day->startOfDay()->toISOString().$day->endOfDay()->toISOString();
            $pages = array_merge($pages, self::createApiPages($transactions, $pageSize, 'Transactions', $prefix));
        });

        return function ($request) use ($pages) {
            $query = $request->data();
            $apiKey = Str::after($request->header('Authorization')[0], 'Bearer ');
            $requestPrefix = 'POST'.$apiKey.$query['Start'].$query['End'];
            $cursor = $requestPrefix.($query['pageId'] ?? 'PAGED');
            $responseBody = collect($pages)->firstWhere('page', $cursor)['data'] ?? null;

            if ($responseBody) {
                return Http::response($responseBody, HttpStatus::HTTP_OK);
            } else {
                return Http::response(['error' => 'Page not found'], HttpStatus::HTTP_NOT_FOUND);
            }
        };
    }

    /**
     * Create a mock handler for the Payliance Query Settlements API. The handler
     * will return paginated responses based on the provided transactions and page pageSize
     * according to the pageId query parameter as per the Payliance API spec.
     *
     * @see https://sandbox.api.payliance.com/index.html
     *
     * @param  array  $apiSettlements  An array of arrays, each containing:
     *                                 - 'apiKey': The API key expected in the Authorization header.
     *                                 - 'settlements': The list of transactions to paginate through.
     *                                 - 'day' (optional): The day for which to filter settlements.
     * @param  int  $pageSize  The number of transactions per page.
     * @return callable A closure that can be used as a mock handler for HTTP requests.
     */
    public static function mockQuerySettlementsApi(array $apiSettlements, int $pageSize = 2)
    {
        $pages = [];
        collect($apiSettlements)->each(function ($apiSettlement) use (&$pages, $pageSize) {
            $apiKey = $apiSettlement['apiKey'];
            $settlements = $apiSettlement['settlements'];
            $day = $apiSettlement['day'] ?? Carbon::today();

            $prefix = 'POST'.$apiKey.$day->startOfDay()->toISOString().$day->endOfDay()->toISOString().'false';
            $pages = array_merge($pages, self::createApiPages($settlements, $pageSize, 'Settlements', $prefix));
        });

        return function ($request) use ($pages) {
            $query = $request->data();
            $apiKey = Str::after($request->header('Authorization')[0], 'Bearer ');
            $requestPrefix = 'POST'.$apiKey.$query['Start'].$query['End'].$query['ExcludeReturnedItems'];
            $cursor = $requestPrefix.($query['pageId'] ?? 'PAGED');
            $responseBody = collect($pages)->firstWhere('page', $cursor)['data'] ?? null;

            if ($responseBody) {
                return Http::response($responseBody, HttpStatus::HTTP_OK);
            } else {
                return Http::response(['error' => 'Page not found'], HttpStatus::HTTP_NOT_FOUND);
            }
        };
    }

    /**
     * Create a mock handler for the Payliance Query Returns API. The handler
     * will return paginated responses based on the provided transactions and page pageSize
     * according to the pageId query parameter as per the Payliance API spec.
     *
     * @see https://sandbox.api.payliance.com/index.html
     *
     * @param  array  $apiReturns  An array of arrays, each containing:
     *                             - 'apiKey': The API key expected in the Authorization header.
     *                             - 'returns': The list of transactions to paginate through.
     *                             - 'day' (optional): The day for which to filter returns.
     * @param  int  $pageSize  The number of transactions per page.
     * @return callable A closure that can be used as a mock handler for HTTP requests.
     */
    public static function mockQueryReturnsApi(array $apiReturns, int $pageSize = 2)
    {
        $pages = [];
        collect($apiReturns)->each(function ($apiReturn) use (&$pages, $pageSize) {
            $apiKey = $apiReturn['apiKey'];
            $returns = $apiReturn['returns'];
            $day = $apiReturn['day'] ?? Carbon::today();

            $prefix = 'POST'.$apiKey.$day->startOfDay()->toISOString().$day->endOfDay()->toISOString();
            $pages = array_merge($pages, self::createApiPages($returns, $pageSize, 'Returns', $prefix));
        });

        return function ($request) use ($pages) {
            $query = $request->data();
            $apiKey = Str::after($request->header('Authorization')[0], 'Bearer ');
            $requestPrefix = 'POST'.$apiKey.$query['Start'].$query['End'];
            $cursor = $requestPrefix.($query['pageId'] ?? 'PAGED');
            $responseBody = collect($pages)->firstWhere('page', $cursor)['data'] ?? null;

            if ($responseBody) {
                return Http::response($responseBody, HttpStatus::HTTP_OK);
            } else {
                return Http::response(['error' => 'Page not found'], HttpStatus::HTTP_NOT_FOUND);
            }
        };
    }
}
