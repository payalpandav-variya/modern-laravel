<?php

use App\Enums\GatewayStatus;
use App\Enums\IngestionStatus;
use App\Enums\SettlementStatus;
use App\Enums\TransactionStatus;
use App\Models\Customer;
use App\Models\DailyPaylianceIngestionJob;
use App\Models\Gateway;
use App\Models\Merchant;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\Payliance\PaylianceApiFixture;

const MIN_TRANSACTIONS = 0;
const MAX_TRANSACTIONS = 100;

// NOTE: These tests run synchronously as they use the sync driver to validate end state
// after command execution but in a live environment will dispatch jobs to the queue for
// asynchronous processing.
describe('Payliance Ingest Artisan Command', function () {
    describe('Given there are no gateways', function () {
        it('should execute the Payliance ingest command successfully', function () {
            $this->artisan('payliance:ingest')
                ->assertExitCode(0);

            $data = DailyPaylianceIngestionJob::first();
            expect($data->ingestion_status)
                ->toBe(IngestionStatus::Ingested)
                ->and($data->gateways_processed)->toBe(0)
                ->and($data->attempts)->toBe(1)
                ->and($data->last_attempted_at->isToday())->toBeTrue()
                ->and($data->completed_at->isToday())->toBeTrue();
        });
    });

    describe('Given there are no active or sandbox gateways', function () {
        beforeEach(function () {
            $this->merchant = Merchant::factory()->create();
            $this->merchant->gateways()->saveMany([
                Gateway::factory()
                    ->inactive()
                    ->make(),
                Gateway::factory()
                    ->inactive()
                    ->make(),
            ]);
        });

        it('should execute the Payliance ingest command successfully', function () {
            $this->artisan('payliance:ingest')
                ->assertExitCode(0);

            $data = DailyPaylianceIngestionJob::first();
            expect($data->ingestion_status)
                ->toBe(IngestionStatus::Ingested)
                ->and($data->gateways_processed)->toBe(0)
                ->and($data->attempts)->toBe(1)
                ->and($data->last_attempted_at->isToday())->toBeTrue()
                ->and($data->completed_at->isToday())->toBeTrue();
        });
    });

    describe('Given there are active and sandbox gateways', function () {
        beforeEach(function () {
            $this->merchant1 = Merchant::factory()->create();
            $this->merchant1->gateways()->saveMany([
                Gateway::factory()
                    ->active()
                    ->make(),
                Gateway::factory()
                    ->inactive()
                    ->make(),
            ]);

            $this->merchant2 = Merchant::factory()->create();
            $this->merchant2->gateways()->saveMany([
                Gateway::factory()
                    ->sandbox()
                    ->make(),
                Gateway::factory()
                    ->inactive()
                    ->make(),
            ]);

            $this->merchant3 = Merchant::factory()->create();
            $this->merchant3->gateways()->saveMany([
                Gateway::factory()
                    ->active()
                    ->make(),
            ]);

            $this->merchant4 = Merchant::factory()->create();
            $this->merchant4->gateways()->saveMany([
                Gateway::factory()
                    ->sandbox()
                    ->make(),
                Gateway::factory()
                    ->inactive()
                    ->make(),
                Gateway::factory()
                    ->inactive()
                    ->make(),
            ]);

            $this->merchant5 = Merchant::factory()->create();
            $this->merchant5->gateways()->saveMany([
                Gateway::factory()
                    ->inactive()
                    ->make(),
                Gateway::factory()
                    ->inactive()
                    ->make(),
            ]);

            // Active
            $this->merchant1Settlements = $this->faker->paylianceSettledTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));
            $this->merchant1Returns = $this->faker->paylianceReturnedTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));

            // Sandbox
            $this->merchant2Settlements = $this->faker->paylianceSettledTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));
            $this->merchant2Returns = $this->faker->paylianceReturnedTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));

            // Active
            $this->merchant3Settlements = $this->faker->paylianceSettledTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));
            $this->merchant3Returns = $this->faker->paylianceReturnedTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));

            // Sandbox
            $this->merchant4Settlements = $this->faker->paylianceSettledTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));
            $this->merchant4Returns = $this->faker->paylianceReturnedTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));

            $this->allTransactions = array_merge(
                $this->merchant1Settlements,
                $this->merchant1Returns,
                $this->merchant2Settlements,
                $this->merchant2Returns,
                $this->merchant3Settlements,
                $this->merchant3Returns,
                $this->merchant4Settlements,
                $this->merchant4Returns,
            );

            Http::fake([
                env('PAYLIANCE_PRODUCTION_API_URL').'/api/v1/echeck/querysettlements*' => PaylianceApiFixture::mockQuerySettlementsApi([
                    [
                        'apiKey' => $this->merchant1->gateways()->where('status', GatewayStatus::Active)->first()->credentials['api_key'],
                        'settlements' => $this->merchant1Settlements,
                    ],
                    [
                        'apiKey' => $this->merchant3->gateways()->where('status', GatewayStatus::Active)->first()->credentials['api_key'],
                        'settlements' => $this->merchant3Settlements,
                    ],
                ]),
                env('PAYLIANCE_PRODUCTION_API_URL').'/api/v1/echeck/queryreturns*' => PaylianceApiFixture::mockQueryReturnsApi([
                    [
                        'apiKey' => $this->merchant1->gateways()->where('status', GatewayStatus::Active)->first()->credentials['api_key'],
                        'returns' => $this->merchant1Returns,
                    ],
                    [
                        'apiKey' => $this->merchant3->gateways()->where('status', GatewayStatus::Active)->first()->credentials['api_key'],
                        'returns' => $this->merchant3Returns,
                    ],
                ]),
                env('PAYLIANCE_STAGING_API_URL').'/api/v1/echeck/querysettlements*' => PaylianceApiFixture::mockQuerySettlementsApi([
                    [
                        'apiKey' => $this->merchant2->gateways()->where('status', GatewayStatus::Sandbox)->first()->credentials['api_key'],
                        'settlements' => $this->merchant2Settlements,
                    ],
                    [
                        'apiKey' => $this->merchant4->gateways()->where('status', GatewayStatus::Sandbox)->first()->credentials['api_key'],
                        'settlements' => $this->merchant4Settlements,
                    ],
                ]),
                env('PAYLIANCE_STAGING_API_URL').'/api/v1/echeck/queryreturns*' => PaylianceApiFixture::mockQueryReturnsApi([
                    [
                        'apiKey' => $this->merchant2->gateways()->where('status', GatewayStatus::Sandbox)->first()->credentials['api_key'],
                        'returns' => $this->merchant2Returns,
                    ],
                    [
                        'apiKey' => $this->merchant4->gateways()->where('status', GatewayStatus::Sandbox)->first()->credentials['api_key'],
                        'returns' => $this->merchant4Returns,
                    ],
                ]),
            ]);
        });

        it('should execute the Payliance ingest command successfully and process the gateways', function () {
            $this->artisan('payliance:ingest')
                ->assertExitCode(0);

            $dailyJob = DailyPaylianceIngestionJob::first();
            expect($dailyJob->ingestion_status)
                ->toBe(IngestionStatus::Ingested)
                ->and($dailyJob->gateways_processed)->toBe(4)
                ->and($dailyJob->attempts)->toBe(1)
                ->and($dailyJob->last_attempted_at->isToday())->toBeTrue()
                ->and($dailyJob->completed_at->isToday())->toBeTrue();

            $transactions = \App\Models\DailyPaylianceTransactionUpdate::all();
            expect($transactions)
                ->toHaveCount(count($this->allTransactions))
                ->each(
                    fn ($transaction, $i) => $transaction
                        ->transaction_id->toBe($this->allTransactions[$i]['UniqueTranId'])
                        ->raw->toEqual($this->allTransactions[$i])
                );
        });
    });

    describe('Given there are active and sandbox gateways but one of the gateways is experiencing difficulties', function () {
        beforeEach(function () {
            $this->merchant1 = Merchant::factory()->create();
            $this->merchant1->gateways()->saveMany([
                Gateway::factory()
                    ->active()
                    ->make(),
                Gateway::factory()
                    ->inactive()
                    ->make(),
            ]);

            $this->merchant2 = Merchant::factory()->create();
            $this->merchant2->gateways()->saveMany([
                Gateway::factory()
                    ->sandbox()
                    ->make(),
                Gateway::factory()
                    ->inactive()
                    ->make(),
            ]);

            $this->merchant3 = Merchant::factory()->create();
            $this->merchant3->gateways()->saveMany([
                Gateway::factory()
                    ->active()
                    ->make(),
            ]);

            $this->merchant4 = Merchant::factory()->create();
            $this->merchant4->gateways()->saveMany([
                Gateway::factory()
                    ->sandbox()
                    ->make(),
                Gateway::factory()
                    ->inactive()
                    ->make(),
                Gateway::factory()
                    ->inactive()
                    ->make(),
            ]);

            $this->merchant5 = Merchant::factory()->create();
            $this->merchant5->gateways()->saveMany([
                Gateway::factory()
                    ->inactive()
                    ->make(),
                Gateway::factory()
                    ->inactive()
                    ->make(),
            ]);

            // Active
            $this->merchant1Settlements = $this->faker->paylianceSettledTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));
            $this->merchant1Returns = $this->faker->paylianceReturnedTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));

            // Active
            $this->merchant3Settlements = $this->faker->paylianceSettledTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));
            $this->merchant3Returns = $this->faker->paylianceReturnedTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));

            // Sandbox
            $this->merchant4Settlements = $this->faker->paylianceSettledTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));
            $this->merchant4Returns = $this->faker->paylianceReturnedTransactions($this->faker->numberBetween(MIN_TRANSACTIONS, MAX_TRANSACTIONS));

            $this->allTransactions = array_merge(
                $this->merchant1Settlements,
                $this->merchant1Returns,
                $this->merchant3Settlements,
                $this->merchant3Returns,
                $this->merchant4Settlements,
                $this->merchant4Returns,
            );

            Http::fake([
                env('PAYLIANCE_PRODUCTION_API_URL').'/api/v1/echeck/querysettlements*' => PaylianceApiFixture::mockQuerySettlementsApi([
                    [
                        'apiKey' => $this->merchant1->gateways()->where('status', GatewayStatus::Active)->first()->credentials['api_key'],
                        'settlements' => $this->merchant1Settlements,
                    ],
                    [
                        'apiKey' => $this->merchant3->gateways()->where('status', GatewayStatus::Active)->first()->credentials['api_key'],
                        'settlements' => $this->merchant3Settlements,
                    ],
                ]),
                env('PAYLIANCE_PRODUCTION_API_URL').'/api/v1/echeck/queryreturns*' => PaylianceApiFixture::mockQueryReturnsApi([
                    [
                        'apiKey' => $this->merchant1->gateways()->where('status', GatewayStatus::Active)->first()->credentials['api_key'],
                        'returns' => $this->merchant1Returns,
                    ],
                    [
                        'apiKey' => $this->merchant3->gateways()->where('status', GatewayStatus::Active)->first()->credentials['api_key'],
                        'returns' => $this->merchant3Returns,
                    ],
                ]),
                env('PAYLIANCE_STAGING_API_URL').'/api/v1/echeck/querysettlements*' => PaylianceApiFixture::mockQuerySettlementsApi([
                    [
                        'apiKey' => $this->merchant4->gateways()->where('status', GatewayStatus::Sandbox)->first()->credentials['api_key'],
                        'settlements' => $this->merchant4Settlements,
                    ],
                ]),
                env('PAYLIANCE_STAGING_API_URL').'/api/v1/echeck/queryreturns*' => PaylianceApiFixture::mockQueryReturnsApi([
                    [
                        'apiKey' => $this->merchant4->gateways()->where('status', GatewayStatus::Sandbox)->first()->credentials['api_key'],
                        'returns' => $this->merchant4Returns,
                    ],
                ]),
            ]);
        });

        it('should execute the Payliance ingest command successfully and process the gateways that it can', function () {
            // Switch to database queue driver and disable retry backoff for testing
            config(['queue.default' => 'database']);
            config(['services.payliance.retry_backoff' => 0]);

            $this->artisan('payliance:ingest')
                ->assertExitCode(0);

            $this->artisan('queue:work', [
                '--max-time' => 10,
            ]);

            $dailyJob = DailyPaylianceIngestionJob::first();
            expect($dailyJob->ingestion_status)
                ->toBe(IngestionStatus::Ingested)
                ->and($dailyJob->gateways_processed)->toBe(3)
                ->and($dailyJob->attempts)->toBe(1)
                ->and($dailyJob->last_attempted_at->isToday())->toBeTrue()
                ->and($dailyJob->completed_at->isToday())->toBeTrue();

            $transactions = \App\Models\DailyPaylianceTransactionUpdate::all();
            expect($transactions)
                ->toHaveCount(count($this->allTransactions))
                ->each(
                    fn ($transaction, $i) => $transaction
                        ->transaction_id->toBe($this->allTransactions[$i]['UniqueTranId'])
                        ->raw->toEqual($this->allTransactions[$i])
                );
        });
    });

    describe('Given a gateway experiences a temporary failure but succeeds on retry', function () {
        beforeEach(function () {
            $this->merchant = Merchant::factory()->create();
            $this->gateway = $this->merchant->gateways()->save(
                Gateway::factory()->active()->make()
            );

            $this->settlements = $this->faker->paylianceSettledTransactions(3);
            $this->returns = $this->faker->paylianceReturnedTransactions(2);

            $this->allTransactions = array_merge(
                $this->settlements,
                $this->returns,
            );

            $apiUrl = env('PAYLIANCE_PRODUCTION_API_URL');

            // Query settlements fails on first attempt, succeeds on retry
            Http::fake([
                $apiUrl.'/api/v1/echeck/querysettlements*' => Http::sequence()
                    ->push([], 500)
                    ->push(['successful' => true, 'Settlements' => $this->settlements, 'PageId' => null], 200),
                $apiUrl.'/api/v1/echeck/queryreturns*' => PaylianceApiFixture::mockQueryReturnsApi([
                    [
                        'apiKey' => $this->gateway->credentials['api_key'],
                        'returns' => $this->returns,
                    ],
                ]),
            ]);
        });

        it('should successfully ingest all data after retry', function () {
            config(['queue.default' => 'database']);
            config(['services.payliance.retry_backoff' => 0]);

            $this->artisan('payliance:ingest')
                ->assertExitCode(0);

            $this->artisan('queue:work', [
                '--stop-when-empty' => true,
                '--tries' => 3,
            ]);

            $dailyJob = DailyPaylianceIngestionJob::first();
            expect($dailyJob->ingestion_status)->toBe(IngestionStatus::Ingested)
                ->and($dailyJob->gateways_processed)->toBe(1)
                ->and($dailyJob->gateways_to_be_processed)->toBe(1)
                ->and($dailyJob->completed_at->isToday())->toBeTrue();

            // Verify only one gateway job exists (no duplicates from retry)
            expect($dailyJob->gatewayJobs)->toHaveCount(1);

            // Verify all transactions were ingested
            $transactions = \App\Models\DailyPaylianceTransactionUpdate::all();
            expect($transactions)
                ->toHaveCount(count($this->allTransactions))
                ->each(
                    fn ($transaction, $i) => $transaction
                        ->transaction_id->toBe($this->allTransactions[$i]['UniqueTranId'])
                        ->raw->toEqual($this->allTransactions[$i])
                );
        });
    });

    describe('Given a custom date is provided via --date option', function () {
        beforeEach(function () {
            $this->targetDate = Carbon::parse('2024-03-15');

            // Set up multiple merchants with active and sandbox gateways
            $this->merchant1 = Merchant::factory()->create();
            $this->merchant1->gateways()->saveMany([
                Gateway::factory()->active()->make(),
                Gateway::factory()->inactive()->make(),
            ]);

            $this->merchant2 = Merchant::factory()->create();
            $this->merchant2->gateways()->saveMany([
                Gateway::factory()->sandbox()->make(),
            ]);

            // Data for the TARGET DATE only - fixture returns 404 for unmatched dates
            $this->merchant1Settlements = $this->faker->paylianceSettledTransactions(3);
            $this->merchant1Returns = $this->faker->paylianceReturnedTransactions(2);

            $this->merchant2Settlements = $this->faker->paylianceSettledTransactions(2);
            $this->merchant2Returns = $this->faker->paylianceReturnedTransactions(1);

            $this->allTransactions = array_merge(
                $this->merchant1Settlements,
                $this->merchant1Returns,
                $this->merchant2Settlements,
                $this->merchant2Returns,
            );

            $productionApiUrl = env('PAYLIANCE_PRODUCTION_API_URL');
            $stagingApiUrl = env('PAYLIANCE_STAGING_API_URL');

            Http::fake([
                $productionApiUrl.'/api/v1/echeck/querysettlements*' => PaylianceApiFixture::mockQuerySettlementsApi([
                    [
                        'apiKey' => $this->merchant1->gateways()->where('status', GatewayStatus::Active)->first()->credentials['api_key'],
                        'settlements' => $this->merchant1Settlements,
                        'day' => $this->targetDate,
                    ],
                ]),
                $productionApiUrl.'/api/v1/echeck/queryreturns*' => PaylianceApiFixture::mockQueryReturnsApi([
                    [
                        'apiKey' => $this->merchant1->gateways()->where('status', GatewayStatus::Active)->first()->credentials['api_key'],
                        'returns' => $this->merchant1Returns,
                        'day' => $this->targetDate,
                    ],
                ]),
                $stagingApiUrl.'/api/v1/echeck/querysettlements*' => PaylianceApiFixture::mockQuerySettlementsApi([
                    [
                        'apiKey' => $this->merchant2->gateways()->where('status', GatewayStatus::Sandbox)->first()->credentials['api_key'],
                        'settlements' => $this->merchant2Settlements,
                        'day' => $this->targetDate,
                    ],
                ]),
                $stagingApiUrl.'/api/v1/echeck/queryreturns*' => PaylianceApiFixture::mockQueryReturnsApi([
                    [
                        'apiKey' => $this->merchant2->gateways()->where('status', GatewayStatus::Sandbox)->first()->credentials['api_key'],
                        'returns' => $this->merchant2Returns,
                        'day' => $this->targetDate,
                    ],
                ]),
            ]);
        });

        it('should fetch settlement data for the specified date using ISO format', function () {
            $this->artisan('payliance:ingest', ['--date' => '2024-03-15'])
                ->assertExitCode(0);

            $dailyJob = DailyPaylianceIngestionJob::first();
            expect($dailyJob->ingestion_status)->toBe(IngestionStatus::Ingested)
                ->and($dailyJob->gateways_processed)->toBe(2)
                ->and($dailyJob->job_date->toDateString())->toBe('2024-03-15');

            $transactions = \App\Models\DailyPaylianceTransactionUpdate::all();
            expect($transactions)
                ->toHaveCount(count($this->allTransactions))
                ->each(
                    fn ($transaction, $i) => $transaction
                        ->transaction_id->toBe($this->allTransactions[$i]['UniqueTranId'])
                        ->raw->toEqual($this->allTransactions[$i])
                );
        });

        it('should fetch settlement data for the specified date using slash format', function () {
            $this->artisan('payliance:ingest', ['--date' => '2024/03/15'])
                ->assertExitCode(0);

            $dailyJob = DailyPaylianceIngestionJob::first();
            expect($dailyJob->ingestion_status)->toBe(IngestionStatus::Ingested)
                ->and($dailyJob->gateways_processed)->toBe(2)
                ->and($dailyJob->job_date->toDateString())->toBe('2024-03-15');

            $transactions = \App\Models\DailyPaylianceTransactionUpdate::all();
            expect($transactions)
                ->toHaveCount(count($this->allTransactions))
                ->each(
                    fn ($transaction, $i) => $transaction
                        ->transaction_id->toBe($this->allTransactions[$i]['UniqueTranId'])
                        ->raw->toEqual($this->allTransactions[$i])
                );
        });

        it('should fetch settlement data for the specified date using human-readable format', function () {
            $this->artisan('payliance:ingest', ['--date' => 'March 15, 2024'])
                ->assertExitCode(0);

            $dailyJob = DailyPaylianceIngestionJob::first();
            expect($dailyJob->ingestion_status)->toBe(IngestionStatus::Ingested)
                ->and($dailyJob->gateways_processed)->toBe(2)
                ->and($dailyJob->job_date->toDateString())->toBe('2024-03-15');

            $transactions = \App\Models\DailyPaylianceTransactionUpdate::all();
            expect($transactions)
                ->toHaveCount(count($this->allTransactions))
                ->each(
                    fn ($transaction, $i) => $transaction
                        ->transaction_id->toBe($this->allTransactions[$i]['UniqueTranId'])
                        ->raw->toEqual($this->allTransactions[$i])
                );
        });
    });

    describe('Given an invalid date is provided via --date option', function () {
        it('should fail with an error when the date format is not parseable', function () {
            $this->artisan('payliance:ingest', ['--date' => 'not-a-valid-date'])
                ->assertExitCode(1)
                ->expectsOutputToContain('Invalid date format');
        });

        it('should fail with an error when a future date is provided', function () {
            $futureDate = Carbon::tomorrow()->format('Y-m-d');

            $this->artisan('payliance:ingest', ['--date' => $futureDate])
                ->assertExitCode(1)
                ->expectsOutputToContain('Cannot fetch settlement data for a future date');
        });
    });

    describe('Given the --settle flag is provided with multiple gateways', function () {
        beforeEach(function () {
            // Use startOfSecond() since standard datetime columns don't store microseconds
            $this->settleDate = now()->addDay()->startOfSecond();

            // === Gateway 1: Active gateway for merchant 1 ===
            $this->merchant1 = Merchant::factory()->create();
            $this->gateway1 = $this->merchant1->gateways()->save(
                Gateway::factory()->active()->make()
            );

            $this->customer1 = Customer::factory()->for($this->merchant1)->create();
            $this->paymentMethod1 = PaymentMethod::factory()->for($this->customer1)->create();
            $this->transaction1 = Transaction::factory()
                ->for($this->merchant1)
                ->for($this->gateway1)
                ->for($this->customer1)
                ->for($this->paymentMethod1)
                ->withPendingState()
                ->create();

            // === Gateway 2: Sandbox gateway for merchant 2 ===
            $this->merchant2 = Merchant::factory()->create();
            $this->gateway2 = $this->merchant2->gateways()->save(
                Gateway::factory()->sandbox()->make()
            );

            $this->customer2 = Customer::factory()->for($this->merchant2)->create();
            $this->paymentMethod2 = PaymentMethod::factory()->for($this->customer2)->create();
            $this->transaction2 = Transaction::factory()
                ->for($this->merchant2)
                ->for($this->gateway2)
                ->for($this->customer2)
                ->for($this->paymentMethod2)
                ->withPendingState()
                ->create();

            // Mock the Payliance API to return settlement data for both transactions
            Http::fake([
                env('PAYLIANCE_PRODUCTION_API_URL').'/api/v1/echeck/querysettlements*' => PaylianceApiFixture::mockQuerySettlementsApi([
                    [
                        'apiKey' => $this->gateway1->credentials['api_key'],
                        'settlements' => [
                            [
                                'UniqueTranId' => $this->transaction1->id,
                                'SettleDate' => $this->settleDate->toDateString(),
                                'Amount' => $this->transaction1->check_amount,
                            ],
                        ],
                    ],
                ]),
                env('PAYLIANCE_PRODUCTION_API_URL').'/api/v1/echeck/queryreturns*' => Http::response(['successful' => true, 'Returns' => [], 'PageId' => null], 200),
                env('PAYLIANCE_STAGING_API_URL').'/api/v1/echeck/querysettlements*' => PaylianceApiFixture::mockQuerySettlementsApi([
                    [
                        'apiKey' => $this->gateway2->credentials['api_key'],
                        'settlements' => [
                            [
                                'UniqueTranId' => $this->transaction2->id,
                                'SettleDate' => $this->settleDate->toDateString(),
                                'Amount' => $this->transaction2->check_amount,
                            ],
                        ],
                    ],
                ]),
                env('PAYLIANCE_STAGING_API_URL').'/api/v1/echeck/queryreturns*' => Http::response(['successful' => true, 'Returns' => [], 'PageId' => null], 200),
            ]);
        });

        it('should ingest and then automatically settle transactions across all gateways', function () {
            $this->artisan('payliance:ingest', ['--settle' => true])
                ->assertExitCode(0);

            // Verify the ingestion job completed both ingestion and settlement
            $ingestionJob = DailyPaylianceIngestionJob::first();
            expect($ingestionJob->ingestion_status)->toBe(IngestionStatus::Ingested)
                ->and($ingestionJob->settlement_status)->toBe(SettlementStatus::Settled)
                ->and($ingestionJob->gateways_processed)->toBe(2)
                ->and($ingestionJob->gateways_settled)->toBe(2);

            // Verify transactions are settled by checking database state
            $this->transaction1->refresh();
            $this->transaction2->refresh();

            expect($this->transaction1->transactionState->state)->toBe(TransactionStatus::Settled)
                ->and($this->transaction1->transactionState->date->toDateString())->toBe($this->settleDate->toDateString())
                ->and($this->transaction2->transactionState->state)->toBe(TransactionStatus::Settled)
                ->and($this->transaction2->transactionState->date->toDateString())->toBe($this->settleDate->toDateString());
        });
    });
});
