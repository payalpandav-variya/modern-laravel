<?php

use App\Enums\SettlementStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Jobs\BeginDailyPaylianceSettlementJob;
use App\Jobs\EndDailyPaylianceSettlementJob;
use App\Jobs\ProcessDailyPaylianceGatewaySettlementJob;
use App\Models\Customer;
use App\Models\DailyPaylianceGatewayIngestionJob;
use App\Models\DailyPaylianceIngestionJob;
use App\Models\DailyPaylianceTransactionUpdate;
use App\Models\Gateway;
use App\Models\Merchant;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;

describe('BeginDailyPaylianceSettlementJob', function () {
    beforeEach(function () {
        Queue::fake();
        Bus::fake();

        $this->merchant1 = Merchant::factory()->create();
        $this->gateway1 = $this->merchant1->gateways()->save(Gateway::factory()->active()->make());

        $this->merchant2 = Merchant::factory()->create();
        $this->gateway2 = $this->merchant2->gateways()->save(Gateway::factory()->active()->make());
    });

    it('should dispatch a ProcessDailyPaylianceGatewaySettlementJob for each gateway job in the ingestion', function () {
        $ingestionJob = DailyPaylianceIngestionJob::factory()
            ->withGatewayCount(2)
            ->create();

        $gatewayJob1 = DailyPaylianceGatewayIngestionJob::factory()
            ->forIngestionJob($ingestionJob)
            ->forGateway($this->gateway1)
            ->create();

        $gatewayJob2 = DailyPaylianceGatewayIngestionJob::factory()
            ->forIngestionJob($ingestionJob)
            ->forGateway($this->gateway2)
            ->create();

        (new BeginDailyPaylianceSettlementJob($ingestionJob))->handle();

        $batch = Bus::batched(fn () => true)->first();
        $jobs = $batch->jobs;

        expect($jobs->count())->toBe(2);
        expect($jobs[0]->gatewayJob->id)->toBe($gatewayJob1->id);
        expect($jobs[1]->gatewayJob->id)->toBe($gatewayJob2->id);
    });

    it('should not dispatch any jobs if the ingestion has no gateway jobs', function () {
        $ingestionJob = DailyPaylianceIngestionJob::factory()
            ->withGatewayCount(0)
            ->create();

        (new BeginDailyPaylianceSettlementJob($ingestionJob))->handle();

        Bus::assertBatchCount(0);
    });

    it('should set settlement_status to Settling when settlement begins', function () {
        $ingestionJob = DailyPaylianceIngestionJob::factory()
            ->withGatewayCount(2)
            ->create();

        DailyPaylianceGatewayIngestionJob::factory()
            ->forIngestionJob($ingestionJob)
            ->forGateway($this->gateway1)
            ->create();

        expect($ingestionJob->settlement_status)->toBeNull();

        (new BeginDailyPaylianceSettlementJob($ingestionJob))->handle();

        $ingestionJob->refresh();
        expect($ingestionJob->settlement_status)->toBe(SettlementStatus::Settling);
    });

    it('should set settlement_status to Settled when no gateways to process', function () {
        $ingestionJob = DailyPaylianceIngestionJob::factory()
            ->withGatewayCount(0)
            ->create();

        expect($ingestionJob->settlement_status)->toBeNull();

        (new BeginDailyPaylianceSettlementJob($ingestionJob))->handle();

        $ingestionJob->refresh();
        expect($ingestionJob->settlement_status)->toBe(SettlementStatus::Settled)
            ->and($ingestionJob->gateways_to_settle)->toBe(0)
            ->and($ingestionJob->gateways_settled)->toBe(0);
    });
});

describe('ProcessDailyPaylianceGatewaySettlementJob', function () {
    beforeEach(function () {
        $this->merchant = Merchant::factory()->create();
        $this->gateway = $this->merchant->gateways()->save(Gateway::factory()->active()->make());
        $this->customer = Customer::factory()->for($this->merchant)->create();
        $this->paymentMethod = PaymentMethod::factory()->for($this->customer)->create();

        $this->ingestionJob = DailyPaylianceIngestionJob::factory()->create();
        $this->gatewayJob = DailyPaylianceGatewayIngestionJob::factory()
            ->forIngestionJob($this->ingestionJob)
            ->forGateway($this->gateway)
            ->create();
    });

    describe('when processing settlement updates that mark transactions as settled', function () {
        it('should update multiple transactions to settled when processing multiple settlement updates', function () {
            $settleDate1 = now()->addDay()->toDateString();
            $settleDate2 = now()->addDays(2)->toDateString();

            $transaction1 = Transaction::factory()
                ->for($this->merchant)
                ->for($this->gateway)
                ->for($this->customer)
                ->for($this->paymentMethod)
                ->withPendingState()
                ->create();

            $transaction2 = Transaction::factory()
                ->for($this->merchant)
                ->for($this->gateway)
                ->for($this->customer)
                ->for($this->paymentMethod)
                ->withPendingState()
                ->create();

            DailyPaylianceTransactionUpdate::factory()
                ->forGatewayJob($this->gatewayJob)
                ->settlement($transaction1, $settleDate1)
                ->create();

            DailyPaylianceTransactionUpdate::factory()
                ->forGatewayJob($this->gatewayJob)
                ->settlement($transaction2, $settleDate2)
                ->create();

            (new ProcessDailyPaylianceGatewaySettlementJob($this->gatewayJob))->handle();

            $transaction1->refresh();
            $transaction2->refresh();

            expect($transaction1->latestTransactionState->state)->toBe(TransactionStatus::Settled)
                ->and($transaction1->latestTransactionState->raw['SettleDate'])->toBe($settleDate1)
                ->and($transaction2->latestTransactionState->state)->toBe(TransactionStatus::Settled)
                ->and($transaction2->latestTransactionState->raw['SettleDate'])->toBe($settleDate2);
        });
    });

    describe('when processing return updates with tranStatus 2 indicating a failed transaction', function () {
        it('should update multiple transactions to failed when processing multiple return updates', function () {
            // Use startOfSecond() since standard datetime columns don't store microseconds
            $returnDate1 = now()->addDay()->startOfSecond();
            $returnDate2 = now()->addDays(2)->startOfSecond();
            $nachaCode1 = fake()->nachaCode();
            $nachaCode2 = fake()->nachaCode();
            $addenda1 = fake()->nachaDescription($nachaCode1);
            $addenda2 = fake()->nachaDescription($nachaCode2);

            $transaction1 = Transaction::factory()
                ->for($this->merchant)
                ->for($this->gateway)
                ->for($this->customer)
                ->for($this->paymentMethod)
                ->withPendingState()
                ->create();

            $transaction2 = Transaction::factory()
                ->for($this->merchant)
                ->for($this->gateway)
                ->for($this->customer)
                ->for($this->paymentMethod)
                ->withPendingState()
                ->create();

            DailyPaylianceTransactionUpdate::factory()
                ->forGatewayJob($this->gatewayJob)
                ->return($transaction1, 2, $returnDate1->toISOString(), $nachaCode1, $addenda1)
                ->create();

            DailyPaylianceTransactionUpdate::factory()
                ->forGatewayJob($this->gatewayJob)
                ->return($transaction2, 2, $returnDate2->toISOString(), $nachaCode2, $addenda2)
                ->create();

            (new ProcessDailyPaylianceGatewaySettlementJob($this->gatewayJob))->handle();

            $transaction1->refresh();
            $transaction2->refresh();

            expect($transaction1->latestTransactionState->state)->toBe(TransactionStatus::Failed)
                ->and($transaction1->latestTransactionState->date->toISOString())->toBe($returnDate1->toISOString())
                ->and($transaction1->latestTransactionState->message)->toBe("{$nachaCode1} - {$addenda1}")
                ->and($transaction2->latestTransactionState->state)->toBe(TransactionStatus::Failed)
                ->and($transaction2->latestTransactionState->date->toISOString())->toBe($returnDate2->toISOString())
                ->and($transaction2->latestTransactionState->message)->toBe("{$nachaCode2} - {$addenda2}");
        });
    });

    describe('when processing return updates with tranStatus 3 indicating a Notification of Change (NOC)', function () {
        it('should add a pending transaction state with NOC message', function () {
            // Use startOfSecond() since standard datetime columns don't store microseconds
            $returnDate = now()->addDay()->startOfSecond();
            $nocCode = fake()->nocCode();
            $addenda = fake()->nocDescription($nocCode);

            $transaction = Transaction::factory()
                ->for($this->merchant)
                ->for($this->gateway)
                ->for($this->customer)
                ->for($this->paymentMethod)
                ->withPendingState()
                ->create();

            DailyPaylianceTransactionUpdate::factory()
                ->forGatewayJob($this->gatewayJob)
                ->return($transaction, 3, $returnDate->toISOString(), $nocCode, $addenda)
                ->create();

            (new ProcessDailyPaylianceGatewaySettlementJob($this->gatewayJob))->handle();

            $transaction->refresh();
            $latestState = $transaction->latestTransactionState;

            expect($latestState->state)->toBe(TransactionStatus::Pending)
                ->and($latestState->date->toISOString())->toBe($returnDate->toISOString())
                ->and($latestState->message)->toBe("{$nocCode} - {$addenda}");
        });
    });

    describe('when processing return updates with tranStatus 1 indicating a chargeback', function () {
        it('should create a chargeback transaction with opposite type and mark original as charged back', function () {
            // Use startOfSecond() since standard datetime columns don't store microseconds
            $returnDate = now()->addDay()->startOfSecond();
            $nachaCode = fake()->nachaCode();
            $addenda = fake()->nachaDescription($nachaCode);

            $transaction = Transaction::factory()
                ->for($this->merchant)
                ->for($this->gateway)
                ->for($this->customer)
                ->for($this->paymentMethod)
                ->withPendingState()
                ->create(['transaction_type' => TransactionType::Debit]);

            DailyPaylianceTransactionUpdate::factory()
                ->forGatewayJob($this->gatewayJob)
                ->return($transaction, 1, $returnDate->toISOString(), $nachaCode, $addenda)
                ->create();

            (new ProcessDailyPaylianceGatewaySettlementJob($this->gatewayJob))->handle();

            $transaction->refresh();
            $chargebackTransaction = $transaction->chargebackTransaction;

            // Original transaction should have chargeback state
            expect($transaction->latestTransactionState->state)->toBe(TransactionStatus::Chargeback)
                ->and($transaction->latestTransactionState->date->toISOString())->toBe($returnDate->toISOString())
                ->and($transaction->latestTransactionState->message)->toBe("{$nachaCode} - {$addenda}")
                ->and($transaction->chargeback_transaction_id)->toBe($chargebackTransaction->id);

            // Chargeback transaction should match original transaction properties
            expect($chargebackTransaction->transaction_type)->toBe(TransactionType::Credit)
                ->and($chargebackTransaction->original_transaction_id)->toBe($transaction->id)
                ->and($chargebackTransaction->merchant_id)->toBe($this->merchant->id)
                ->and($chargebackTransaction->gateway_id)->toBe($this->gateway->id)
                ->and($chargebackTransaction->customer_id)->toBe($this->customer->id)
                ->and($chargebackTransaction->payment_method_id)->toBe($this->paymentMethod->id)
                ->and($chargebackTransaction->check_amount)->toBe($transaction->check_amount);

            // Chargeback transaction should have unknown state with appropriate message
            expect($chargebackTransaction->latestTransactionState->state)->toBe(TransactionStatus::Unknown)
                ->and($chargebackTransaction->latestTransactionState->message)->toBe("Automatic chargeback for {$transaction->id}, please check your account");
        });
    });

    describe('when processing updates for transactions not in our system', function () {
        it('should skip settlement updates for non-existent transactions and continue processing others', function () {
            $settleDate = now()->addDay()->toDateString();

            $transaction = Transaction::factory()
                ->for($this->merchant)
                ->for($this->gateway)
                ->for($this->customer)
                ->for($this->paymentMethod)
                ->withPendingState()
                ->create();

            // Create settlement update for non-existent transaction
            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $this->gatewayJob->id,
                'gateway_id' => $this->gateway->id,
                'transaction_id' => 'non-existent-transaction-id',
                'source' => 'settlement',
                'raw' => [
                    'UniqueTranId' => 'non-existent-transaction-id',
                    'SettleDate' => $settleDate,
                    'Amount' => 1000,
                ],
            ]);

            // Create settlement update for real transaction
            DailyPaylianceTransactionUpdate::factory()
                ->forGatewayJob($this->gatewayJob)
                ->settlement($transaction, $settleDate)
                ->create();

            // Job should complete without error
            (new ProcessDailyPaylianceGatewaySettlementJob($this->gatewayJob))->handle();

            $transaction->refresh();
            $this->gatewayJob->refresh();

            // Real transaction should still be processed
            expect($transaction->latestTransactionState->state)->toBe(TransactionStatus::Settled)
                ->and($this->gatewayJob->settlement_status)->toBe(SettlementStatus::Settled);
        });

        it('should skip return updates for non-existent transactions and continue processing others', function () {
            $returnDate = now()->addDay()->toDateString();
            $nachaCode = fake()->nachaCode();
            $addenda = fake()->nachaDescription($nachaCode);

            $transaction = Transaction::factory()
                ->for($this->merchant)
                ->for($this->gateway)
                ->for($this->customer)
                ->for($this->paymentMethod)
                ->withPendingState()
                ->create();

            // Create return update for non-existent transaction
            DailyPaylianceTransactionUpdate::create([
                'daily_payliance_gateway_ingestion_job_id' => $this->gatewayJob->id,
                'gateway_id' => $this->gateway->id,
                'transaction_id' => 'non-existent-transaction-id',
                'source' => 'return',
                'raw' => [
                    'UniqueTranId' => 'non-existent-transaction-id',
                    'TranStatus' => 1,
                    'DateReturned' => $returnDate,
                    'ReturnReason' => $nachaCode,
                    'Addenda' => $addenda,
                    'Amount' => 1000,
                ],
            ]);

            // Create return update for real transaction
            DailyPaylianceTransactionUpdate::factory()
                ->forGatewayJob($this->gatewayJob)
                ->return($transaction, 2, $returnDate, $nachaCode, $addenda)
                ->create();

            // Job should complete without error
            (new ProcessDailyPaylianceGatewaySettlementJob($this->gatewayJob))->handle();

            $transaction->refresh();
            $this->gatewayJob->refresh();

            // Real transaction should still be processed
            expect($transaction->latestTransactionState->state)->toBe(TransactionStatus::Failed)
                ->and($this->gatewayJob->settlement_status)->toBe(SettlementStatus::Settled);
        });
    });

    describe('when processing duplicate updates to prevent creating duplicate states', function () {
        it('should not create duplicate states when processing the same settlement update twice', function () {
            $settleDate = now()->addDay()->toDateString();

            $transaction = Transaction::factory()
                ->for($this->merchant)
                ->for($this->gateway)
                ->for($this->customer)
                ->for($this->paymentMethod)
                ->withPendingState()
                ->create();

            DailyPaylianceTransactionUpdate::factory()
                ->forGatewayJob($this->gatewayJob)
                ->settlement($transaction, $settleDate)
                ->create();

            // First run
            (new ProcessDailyPaylianceGatewaySettlementJob($this->gatewayJob))->handle();

            $statesAfterFirstRun = $transaction->fresh()->transactionStates()->count();

            // Second ingestion with same data
            $ingestionJob2 = DailyPaylianceIngestionJob::factory()->create();
            $gatewayJob2 = DailyPaylianceGatewayIngestionJob::factory()
                ->forIngestionJob($ingestionJob2)
                ->forGateway($this->gateway)
                ->create();

            DailyPaylianceTransactionUpdate::factory()
                ->forGatewayJob($gatewayJob2)
                ->settlement($transaction, $settleDate)
                ->create();

            // Second run
            (new ProcessDailyPaylianceGatewaySettlementJob($gatewayJob2))->handle();

            $statesAfterSecondRun = $transaction->fresh()->transactionStates()->count();

            // Should NOT have created a duplicate state
            expect($statesAfterSecondRun)->toBe($statesAfterFirstRun);
        });
    });

    describe('when successfully completing the job', function () {
        it('should mark gateway job as processed after successfully processing all updates', function () {
            $settleDate = now()->addDay()->toDateString();

            $transaction = Transaction::factory()
                ->for($this->merchant)
                ->for($this->gateway)
                ->for($this->customer)
                ->for($this->paymentMethod)
                ->withPendingState()
                ->create();

            DailyPaylianceTransactionUpdate::factory()
                ->forGatewayJob($this->gatewayJob)
                ->settlement($transaction, $settleDate)
                ->create();

            (new ProcessDailyPaylianceGatewaySettlementJob($this->gatewayJob))->handle();

            $this->gatewayJob->refresh();

            expect($this->gatewayJob->settlement_status)->toBe(SettlementStatus::Settled);
        });
    });

    describe('when the job fails due to an exception', function () {
        it('should mark gateway job settlement_status as Failed', function () {
            $job = new ProcessDailyPaylianceGatewaySettlementJob($this->gatewayJob);

            expect($this->gatewayJob->settlement_status)->toBeNull();

            // Simulate job failure
            $job->failed(new \Exception('Test exception'));

            $this->gatewayJob->refresh();

            expect($this->gatewayJob->settlement_status)->toBe(SettlementStatus::Failed);
        });
    });
});

describe('EndDailyPaylianceSettlementJob', function () {
    beforeEach(function () {
        $this->merchant1 = Merchant::factory()->create();
        $this->gateway1 = $this->merchant1->gateways()->save(Gateway::factory()->active()->make());

        $this->merchant2 = Merchant::factory()->create();
        $this->gateway2 = $this->merchant2->gateways()->save(Gateway::factory()->active()->make());

        $this->merchant3 = Merchant::factory()->create();
        $this->gateway3 = $this->merchant3->gateways()->save(Gateway::factory()->active()->make());
    });

    it('should mark ingestion job as processed and set counts when all gateway jobs succeeded', function () {
        $ingestionJob = DailyPaylianceIngestionJob::factory()
            ->withGatewayCount(2)
            ->create();

        DailyPaylianceGatewayIngestionJob::factory()
            ->forIngestionJob($ingestionJob)
            ->forGateway($this->gateway1)
            ->settlementSettled()
            ->create();

        DailyPaylianceGatewayIngestionJob::factory()
            ->forIngestionJob($ingestionJob)
            ->forGateway($this->gateway2)
            ->settlementSettled()
            ->create();

        (new EndDailyPaylianceSettlementJob($ingestionJob))->handle();

        $ingestionJob->refresh();

        expect($ingestionJob->settlement_status)->toBe(SettlementStatus::Settled)
            ->and($ingestionJob->gateways_to_settle)->toBe(2)
            ->and($ingestionJob->gateways_settled)->toBe(2);
    });

    it('should mark ingestion job as processed with partial counts when some gateway jobs failed', function () {
        $ingestionJob = DailyPaylianceIngestionJob::factory()
            ->withGatewayCount(3)
            ->create();

        DailyPaylianceGatewayIngestionJob::factory()
            ->forIngestionJob($ingestionJob)
            ->forGateway($this->gateway1)
            ->settlementSettled()
            ->create();

        DailyPaylianceGatewayIngestionJob::factory()
            ->forIngestionJob($ingestionJob)
            ->forGateway($this->gateway2)
            ->settlementFailed()
            ->create();

        DailyPaylianceGatewayIngestionJob::factory()
            ->forIngestionJob($ingestionJob)
            ->forGateway($this->gateway3)
            ->settlementSettled()
            ->create();

        (new EndDailyPaylianceSettlementJob($ingestionJob))->handle();

        $ingestionJob->refresh();

        expect($ingestionJob->settlement_status)->toBe(SettlementStatus::Settled)
            ->and($ingestionJob->gateways_to_settle)->toBe(3)
            ->and($ingestionJob->gateways_settled)->toBe(2);
    });
});
