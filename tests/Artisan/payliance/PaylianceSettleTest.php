<?php

use App\Enums\IngestionStatus;
use App\Enums\SettlementStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Customer;
use App\Models\DailyPaylianceGatewayIngestionJob;
use App\Models\DailyPaylianceIngestionJob;
use App\Models\DailyPaylianceTransactionUpdate;
use App\Models\Gateway;
use App\Models\Merchant;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Fixtures\Payliance\PaylianceApiFixture;

describe('Payliance Settle Artisan Command', function () {
    describe('Given an invalid ingestion ID is provided', function () {
        it('should fail with an error indicating the ingestion job was not found', function () {
            $nonExistentId = Str::ulid()->toString();

            $this->artisan('payliance:settle', ['--ingestion' => $nonExistentId])
                ->assertExitCode(1)
                ->expectsOutputToContain("Ingestion job with ID '{$nonExistentId}' not found");
        });
    });

    describe('Given an ingestion job that is still ingesting', function () {
        it('should fail with an error showing the current ingestion status', function () {
            $ingestionJob = DailyPaylianceIngestionJob::factory()
                ->ingesting()
                ->create();

            $this->artisan('payliance:settle', ['--ingestion' => $ingestionJob->id])
                ->assertExitCode(1)
                ->expectsOutputToContain("Ingestion job is not ready for settlement. Current status: 'ingesting'");
        });
    });

    describe('Given no ingestion ID is provided and there are no active gateways', function () {
        it('should fail with an error indicating no active gateways were found', function () {
            $this->artisan('payliance:settle')
                ->assertExitCode(1)
                ->expectsOutputToContain('No active gateways found');
        });
    });

    describe('Given no ingestion ID is provided but there are active gateways with pending transactions', function () {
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

        it('should run ingestion and then automatically settle transactions across all gateways', function () {
            $this->artisan('payliance:settle')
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

    describe('Given a valid ingestion ID with settlement transaction updates', function () {
        beforeEach(function () {
            // Use startOfSecond() since standard datetime columns don't store microseconds
            $this->settleDate = now()->addDay()->startOfSecond();

            // Set up user with API key and merchant via API
            setupGlobalSuperAdmin();
            setupMerchantsForGlobalSuperAdmin(1);

            // Get the merchant model from the API response
            $this->merchantModel = Merchant::find($this->merchant['id']);

            $this->gateway = $this->merchantModel->gateways()->save(
                Gateway::factory()->active()->make()
            );

            // Set up customer and payment method
            $this->customerModel = Customer::factory()->for($this->merchantModel)->create();
            $this->paymentMethod = PaymentMethod::factory()->for($this->customerModel)->create();

            // Create pending transaction
            $this->transaction = Transaction::factory()
                ->for($this->merchantModel)
                ->for($this->gateway)
                ->for($this->customerModel)
                ->for($this->paymentMethod)
                ->withPendingState()
                ->create();

            // Create a completed ingestion job
            $this->ingestionJob = DailyPaylianceIngestionJob::create([
                'ingestion_status' => IngestionStatus::Ingested,
                'gateways_to_be_processed' => 1,
                'gateways_processed' => 1,
                'attempts' => 1,
                'last_attempted_at' => now(),
                'completed_at' => now(),
                'job_date' => now()->toDateString(),
            ]);

            // Create gateway job
            $this->gatewayJob = DailyPaylianceGatewayIngestionJob::create([
                'daily_payliance_ingestion_job_id' => $this->ingestionJob->id,
                'gateway_id' => $this->gateway->id,
                'ingestion_status' => IngestionStatus::Ingested,
                'attempts' => 1,
                'job_date' => now()->toDateString(),
                'last_attempted_at' => now(),
                'window_start' => now()->startOfDay(),
                'window_end' => now()->endOfDay(),
            ]);

            // Create settlement transaction update matching our transaction
            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $this->gatewayJob->id,
                'gateway_id' => $this->gateway->id,
                'transaction_id' => $this->transaction->id,
                'source' => 'settlement',
                'raw' => [
                    'UniqueTranId' => $this->transaction->id,
                    'SettleDate' => $this->settleDate->toISOString(),
                    'Amount' => $this->transaction->check_amount,
                ],
            ]);

            // Clear auth guards after setup
            $this->app['auth']->forgetGuards();
        });

        it('should mark matching transactions as settled with correct settle date', function () {
            $this->artisan('payliance:settle', ['--ingestion' => $this->ingestionJob->id])
                ->assertExitCode(0);

            // Verify via API that the transaction is now settled with correct date
            $this
                ->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson("/api/v1/merchants/{$this->merchant['id']}/customers/{$this->customerModel->id}/transactions/{$this->transaction->id}")
                ->assertOk()
                ->assertJsonPath('data.transaction_state.state', TransactionStatus::Settled->value)
                ->assertJsonPath('data.transaction_state.date', $this->settleDate->toISOString());
        });
    });

    describe('Given a comprehensive settlement scenario with multiple gateways, transaction types, and edge cases', function () {
        it('should correctly process settlements, returns, chargebacks, NOCs, and skip unknown transactions across multiple gateways', function () {
            // Use startOfSecond() since standard datetime columns don't store microseconds
            $settleDate = now()->addDay()->startOfSecond();
            $returnDate = now()->addDays(2)->startOfSecond();
            $nachaCode = fake()->nachaCode();
            $nachaDescription = fake()->nachaDescription($nachaCode);
            $nocCode = fake()->nocCode();
            $nocDescription = fake()->nocDescription($nocCode);

            setupGlobalSuperAdmin();
            setupMerchantsForGlobalSuperAdmin(2);

            // === Gateway 1: Merchant 1 with settlements and failed returns ===
            $merchantModel1 = Merchant::find($this->merchant['id']);
            $gateway1 = $merchantModel1->gateways()->save(Gateway::factory()->active()->make());
            $customer1 = Customer::factory()->for($merchantModel1)->create();
            $paymentMethod1 = PaymentMethod::factory()->for($customer1)->create();

            $settledTransaction1 = Transaction::factory()
                ->for($merchantModel1)->for($gateway1)->for($customer1)->for($paymentMethod1)
                ->withPendingState()->create();

            $failedTransaction = Transaction::factory()
                ->for($merchantModel1)->for($gateway1)->for($customer1)->for($paymentMethod1)
                ->withPendingState()->create();

            // === Gateway 2: Merchant 2 with chargeback and NOC ===
            $merchantModel2 = Merchant::find($this->anotherMerchant['id']);
            $gateway2 = $merchantModel2->gateways()->save(Gateway::factory()->active()->make());
            $customer2 = Customer::factory()->for($merchantModel2)->create();
            $paymentMethod2 = PaymentMethod::factory()->for($customer2)->create();

            $chargebackTransaction = Transaction::factory()
                ->for($merchantModel2)->for($gateway2)->for($customer2)->for($paymentMethod2)
                ->withPendingState()->create(['transaction_type' => TransactionType::Debit]);

            $nocTransaction = Transaction::factory()
                ->for($merchantModel2)->for($gateway2)->for($customer2)->for($paymentMethod2)
                ->withPendingState()->create();

            $settledTransaction2 = Transaction::factory()
                ->for($merchantModel2)->for($gateway2)->for($customer2)->for($paymentMethod2)
                ->withPendingState()->create();

            // === Create ingestion job with both gateways ===
            $ingestionJob = DailyPaylianceIngestionJob::create([
                'ingestion_status' => IngestionStatus::Ingested,
                'gateways_to_be_processed' => 2,
                'gateways_processed' => 2,
                'attempts' => 1,
                'last_attempted_at' => now(),
                'completed_at' => now(),
                'job_date' => now()->toDateString(),
            ]);

            $gatewayJob1 = DailyPaylianceGatewayIngestionJob::create([
                'daily_payliance_ingestion_job_id' => $ingestionJob->id,
                'gateway_id' => $gateway1->id,
                'ingestion_status' => IngestionStatus::Ingested,
                'attempts' => 1,
                'job_date' => now()->toDateString(),
                'last_attempted_at' => now(),
                'window_start' => now()->startOfDay(),
                'window_end' => now()->endOfDay(),
            ]);

            $gatewayJob2 = DailyPaylianceGatewayIngestionJob::create([
                'daily_payliance_ingestion_job_id' => $ingestionJob->id,
                'gateway_id' => $gateway2->id,
                'ingestion_status' => IngestionStatus::Ingested,
                'attempts' => 1,
                'job_date' => now()->toDateString(),
                'last_attempted_at' => now(),
                'window_start' => now()->startOfDay(),
                'window_end' => now()->endOfDay(),
            ]);

            // === Gateway 1 transaction updates ===
            // Settlement
            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $gatewayJob1->id,
                'gateway_id' => $gateway1->id,
                'transaction_id' => $settledTransaction1->id,
                'source' => 'settlement',
                'raw' => [
                    'UniqueTranId' => $settledTransaction1->id,
                    'SettleDate' => $settleDate->toISOString(),
                    'Amount' => $settledTransaction1->check_amount,
                ],
            ]);

            // Failed return (tranStatus 2)
            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $gatewayJob1->id,
                'gateway_id' => $gateway1->id,
                'transaction_id' => $failedTransaction->id,
                'source' => 'return',
                'raw' => [
                    'UniqueTranId' => $failedTransaction->id,
                    'TranStatus' => 2,
                    'DateReturned' => $returnDate->toISOString(),
                    'ReturnReason' => $nachaCode,
                    'Addenda' => $nachaDescription,
                    'Amount' => $failedTransaction->check_amount,
                ],
            ]);

            // Unknown transaction (should skip)
            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $gatewayJob1->id,
                'gateway_id' => $gateway1->id,
                'transaction_id' => 'non-existent-transaction-id',
                'source' => 'settlement',
                'raw' => [
                    'UniqueTranId' => 'non-existent-transaction-id',
                    'SettleDate' => $settleDate->toISOString(),
                    'Amount' => 99999,
                ],
            ]);

            // === Gateway 2 transaction updates ===
            // Chargeback (tranStatus 1)
            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $gatewayJob2->id,
                'gateway_id' => $gateway2->id,
                'transaction_id' => $chargebackTransaction->id,
                'source' => 'return',
                'raw' => [
                    'UniqueTranId' => $chargebackTransaction->id,
                    'TranStatus' => 1,
                    'DateReturned' => $returnDate->toISOString(),
                    'ReturnReason' => $nachaCode,
                    'Addenda' => $nachaDescription,
                    'Amount' => $chargebackTransaction->check_amount,
                ],
            ]);

            // NOC (tranStatus 3)
            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $gatewayJob2->id,
                'gateway_id' => $gateway2->id,
                'transaction_id' => $nocTransaction->id,
                'source' => 'return',
                'raw' => [
                    'UniqueTranId' => $nocTransaction->id,
                    'TranStatus' => 3,
                    'DateReturned' => $returnDate->toISOString(),
                    'ReturnReason' => $nocCode,
                    'Addenda' => $nocDescription,
                    'Amount' => $nocTransaction->check_amount,
                ],
            ]);

            // Settlement
            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $gatewayJob2->id,
                'gateway_id' => $gateway2->id,
                'transaction_id' => $settledTransaction2->id,
                'source' => 'settlement',
                'raw' => [
                    'UniqueTranId' => $settledTransaction2->id,
                    'SettleDate' => $settleDate->toISOString(),
                    'Amount' => $settledTransaction2->check_amount,
                ],
            ]);

            $this->app['auth']->forgetGuards();

            // === Execute the settlement command ===
            $this->artisan('payliance:settle', ['--ingestion' => $ingestionJob->id])
                ->assertExitCode(0);

            // === Verify Gateway 1 transactions via API ===
            // Settled transaction
            $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson("/api/v1/merchants/{$this->merchant['id']}/customers/{$customer1->id}/transactions/{$settledTransaction1->id}")
                ->assertOk()
                ->assertJsonPath('data.transaction_state.state', TransactionStatus::Settled->value)
                ->assertJsonPath('data.transaction_state.date', $settleDate->toISOString());

            // Failed transaction
            $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson("/api/v1/merchants/{$this->merchant['id']}/customers/{$customer1->id}/transactions/{$failedTransaction->id}")
                ->assertOk()
                ->assertJsonPath('data.transaction_state.state', TransactionStatus::Failed->value)
                ->assertJsonPath('data.transaction_state.message', "{$nachaCode} - {$nachaDescription}");

            // === Verify Gateway 2 transactions via API ===
            // Chargeback - fetch original transaction and verify state
            $originalResponse = $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson("/api/v1/merchants/{$this->anotherMerchant['id']}/customers/{$customer2->id}/transactions/{$chargebackTransaction->id}")
                ->assertOk()
                ->assertJsonPath('data.transaction_state.state', TransactionStatus::Chargeback->value);

            // Use chargeback_transaction_id from response to fetch and verify chargeback transaction
            $chargebackTransactionId = $originalResponse->json('data.chargeback_transaction_id');
            expect($chargebackTransactionId)->not->toBeNull();

            $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson("/api/v1/merchants/{$this->anotherMerchant['id']}/customers/{$customer2->id}/transactions/{$chargebackTransactionId}")
                ->assertOk()
                ->assertJsonPath('data.transaction_type', TransactionType::Credit->value)
                ->assertJsonPath('data.original_transaction_id', $chargebackTransaction->id)
                ->assertJsonPath('data.transaction_state.state', TransactionStatus::Unknown->value);

            // NOC transaction (should be pending)
            $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson("/api/v1/merchants/{$this->anotherMerchant['id']}/customers/{$customer2->id}/transactions/{$nocTransaction->id}")
                ->assertOk()
                ->assertJsonPath('data.transaction_state.state', TransactionStatus::Pending->value)
                ->assertJsonPath('data.transaction_state.message', "{$nocCode} - {$nocDescription}");

            // Second settled transaction
            $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson("/api/v1/merchants/{$this->anotherMerchant['id']}/customers/{$customer2->id}/transactions/{$settledTransaction2->id}")
                ->assertOk()
                ->assertJsonPath('data.transaction_state.state', TransactionStatus::Settled->value);

            // === Verify job statuses ===
            $gatewayJob1->refresh();
            $gatewayJob2->refresh();
            $ingestionJob->refresh();

            expect($gatewayJob1->settlement_status)->toBe(SettlementStatus::Settled)
                ->and($gatewayJob2->settlement_status)->toBe(SettlementStatus::Settled)
                ->and($ingestionJob->settlement_status)->toBe(SettlementStatus::Settled)
                ->and($ingestionJob->gateways_to_settle)->toBe(2)
                ->and($ingestionJob->gateways_settled)->toBe(2);
        });
    });

    describe('Given a re-run of historic settlement with already-processed data', function () {
        it('should not create duplicate states when processing the same update twice', function () {
            // Use startOfSecond() since standard datetime columns don't store microseconds
            $settleDate = now()->addDay()->startOfSecond();

            setupGlobalSuperAdmin();
            setupMerchantsForGlobalSuperAdmin(1);

            $merchantModel = Merchant::find($this->merchant['id']);
            $gateway = $merchantModel->gateways()->save(Gateway::factory()->active()->make());
            $customer = Customer::factory()->for($merchantModel)->create();
            $paymentMethod = PaymentMethod::factory()->for($customer)->create();

            $transaction = Transaction::factory()
                ->for($merchantModel)->for($gateway)->for($customer)->for($paymentMethod)
                ->withPendingState()->create();

            // First ingestion job
            $ingestionJob1 = DailyPaylianceIngestionJob::create([
                'ingestion_status' => IngestionStatus::Ingested,
                'gateways_to_be_processed' => 1,
                'gateways_processed' => 1,
                'attempts' => 1,
                'last_attempted_at' => now(),
                'completed_at' => now(),
                'job_date' => now()->toDateString(),
            ]);

            $gatewayJob1 = DailyPaylianceGatewayIngestionJob::create([
                'daily_payliance_ingestion_job_id' => $ingestionJob1->id,
                'gateway_id' => $gateway->id,
                'ingestion_status' => IngestionStatus::Ingested,
                'attempts' => 1,
                'job_date' => now()->toDateString(),
                'last_attempted_at' => now(),
                'window_start' => now()->startOfDay(),
                'window_end' => now()->endOfDay(),
            ]);

            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $gatewayJob1->id,
                'gateway_id' => $gateway->id,
                'transaction_id' => $transaction->id,
                'source' => 'settlement',
                'raw' => [
                    'UniqueTranId' => $transaction->id,
                    'SettleDate' => $settleDate->toISOString(),
                    'Amount' => $transaction->check_amount,
                ],
            ]);

            $this->app['auth']->forgetGuards();

            // First settlement run
            $this->artisan('payliance:settle', ['--ingestion' => $ingestionJob1->id])
                ->assertExitCode(0);

            // Count states after first run
            $statesAfterFirstRun = $transaction->fresh()->transactionStates()->count();

            // Second ingestion job with the SAME settlement data (simulating historic re-run)
            $ingestionJob2 = DailyPaylianceIngestionJob::create([
                'ingestion_status' => IngestionStatus::Ingested,
                'gateways_to_be_processed' => 1,
                'gateways_processed' => 1,
                'attempts' => 1,
                'last_attempted_at' => now(),
                'completed_at' => now(),
                'job_date' => now()->toDateString(),
            ]);

            $gatewayJob2 = DailyPaylianceGatewayIngestionJob::create([
                'daily_payliance_ingestion_job_id' => $ingestionJob2->id,
                'gateway_id' => $gateway->id,
                'ingestion_status' => IngestionStatus::Ingested,
                'attempts' => 1,
                'job_date' => now()->toDateString(),
                'last_attempted_at' => now(),
                'window_start' => now()->startOfDay(),
                'window_end' => now()->endOfDay(),
            ]);

            // Same settlement data as before
            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $gatewayJob2->id,
                'gateway_id' => $gateway->id,
                'transaction_id' => $transaction->id,
                'source' => 'settlement',
                'raw' => [
                    'UniqueTranId' => $transaction->id,
                    'SettleDate' => $settleDate->toISOString(),
                    'Amount' => $transaction->check_amount,
                ],
            ]);

            // Second settlement run (historic re-run)
            $this->artisan('payliance:settle', ['--ingestion' => $ingestionJob2->id])
                ->assertExitCode(0);

            // Should NOT have created a duplicate state
            $statesAfterSecondRun = $transaction->fresh()->transactionStates()->count();
            expect($statesAfterSecondRun)->toBe($statesAfterFirstRun);
        });
    });

    describe('Given out-of-order event dates (return dated after settlement but processed first)', function () {
        it('should show the return state as current since it has a later date', function () {
            // Use startOfSecond() since standard datetime columns don't store microseconds
            $settleDate = now()->addDay()->startOfSecond();
            $returnDate = now()->addDays(2)->startOfSecond(); // Return happened AFTER settlement
            $nachaCode = fake()->nachaCode();
            $nachaDescription = fake()->nachaDescription($nachaCode);

            setupGlobalSuperAdmin();
            setupMerchantsForGlobalSuperAdmin(1);

            $merchantModel = Merchant::find($this->merchant['id']);
            $gateway = $merchantModel->gateways()->save(Gateway::factory()->active()->make());
            $customer = Customer::factory()->for($merchantModel)->create();
            $paymentMethod = PaymentMethod::factory()->for($customer)->create();

            $transaction = Transaction::factory()
                ->for($merchantModel)->for($gateway)->for($customer)->for($paymentMethod)
                ->withPendingState()->create();

            $ingestionJob = DailyPaylianceIngestionJob::create([
                'ingestion_status' => IngestionStatus::Ingested,
                'gateways_to_be_processed' => 1,
                'gateways_processed' => 1,
                'attempts' => 1,
                'last_attempted_at' => now(),
                'completed_at' => now(),
                'job_date' => now()->toDateString(),
            ]);

            $gatewayJob = DailyPaylianceGatewayIngestionJob::create([
                'daily_payliance_ingestion_job_id' => $ingestionJob->id,
                'gateway_id' => $gateway->id,
                'ingestion_status' => IngestionStatus::Ingested,
                'attempts' => 1,
                'job_date' => now()->toDateString(),
                'last_attempted_at' => now(),
                'window_start' => now()->startOfDay(),
                'window_end' => now()->endOfDay(),
            ]);

            // IMPORTANT: Return (24th) is listed BEFORE settlement (23rd) in the updates
            // This simulates receiving data out of order

            // Return dated 24th - processed first
            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $gatewayJob->id,
                'gateway_id' => $gateway->id,
                'transaction_id' => $transaction->id,
                'source' => 'return',
                'raw' => [
                    'UniqueTranId' => $transaction->id,
                    'TranStatus' => 2, // Failed return
                    'DateReturned' => $returnDate->toISOString(),
                    'ReturnReason' => $nachaCode,
                    'Addenda' => $nachaDescription,
                    'Amount' => $transaction->check_amount,
                ],
            ]);

            // Settlement dated 23rd - processed second
            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $gatewayJob->id,
                'gateway_id' => $gateway->id,
                'transaction_id' => $transaction->id,
                'source' => 'settlement',
                'raw' => [
                    'UniqueTranId' => $transaction->id,
                    'SettleDate' => $settleDate->toISOString(),
                    'Amount' => $transaction->check_amount,
                ],
            ]);

            $this->app['auth']->forgetGuards();

            // Execute settlement command
            $this->artisan('payliance:settle', ['--ingestion' => $ingestionJob->id])
                ->assertExitCode(0);

            // The current state should be Failed (from return on 24th),
            // NOT Settled (from settlement on 23rd)
            $this->withHeader('Authorization', "Bearer {$this->globalSuperAdmin->api_key}")
                ->getJson("/api/v1/merchants/{$this->merchant['id']}/customers/{$customer->id}/transactions/{$transaction->id}")
                ->assertOk()
                ->assertJsonPath('data.transaction_state.state', TransactionStatus::Failed->value)
                ->assertJsonPath('data.transaction_state.date', $returnDate->toISOString());
        });
    });
});
