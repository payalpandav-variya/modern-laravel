<?php

use App\Enums\GatewayStatus;
use App\Enums\IngestionStatus;
use App\Enums\PaylianceSourceType;
use App\Jobs\BeginDailyPaylianceIngestionJob;
use App\Jobs\BeginDailyPaylianceSettlementJob;
use App\Jobs\EndDailyPaylianceIngestionJob;
use App\Jobs\FetchDailyPaylianceIngestionJob;
use App\Models\DailyPaylianceGatewayIngestionJob;
use App\Models\DailyPaylianceIngestionJob;
use App\Models\Gateway;
use App\Models\Merchant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\HttpFoundation\Response as HttpStatus;
use Tests\Fixtures\Payliance\PaylianceApiFixture;

describe('StartDailyPaylianceIngestionJob', function () {
    beforeEach(function () {
        Queue::fake();
        Bus::fake();
    });

    it('should create an empty DailyPaylianceIngestionJob and immediately push an EndDailyPaylianceIngestionJob if there are no gateways', function () {
        new BeginDailyPaylianceIngestionJob()->handle();
        $job = DailyPaylianceIngestionJob::first();

        expect($job->id)->toBeUlid()
            ->and($job->gateways_to_be_processed)->toBe(0)
            ->and($job->gateways_processed)->toBe(0)
            ->and($job->ingestion_status)->toBe(IngestionStatus::Ingesting)
            ->and($job->attempts)->toBe(1)
            ->and($job->job_date->isToday())->toBeTrue()
            ->and($job->last_attempted_at->isToday())->toBeTrue()
            ->and($job->completed_at)->toBeNull();

        Bus::assertBatchCount(0);
        Bus::assertDispatched(EndDailyPaylianceIngestionJob::class, function ($qjob) use ($job) {
            return $qjob->ingestionJob->id == $job->id;
        });
    });

    it('should create a DailyPaylianceIngestionJob and immediately push an EndDailyPaylianceIngestionJob if there are only inactive gateways', function () {
        Merchant::factory()
            ->count(2)
            ->create()
            ->each(function (Merchant $merchant) {
                $merchant->gateways()->saveMany(
                    Gateway::factory()
                        ->inactive()
                        ->count(2)
                        ->make()
                );
            });

        Queue::fake();

        new BeginDailyPaylianceIngestionJob()->handle();
        $job = DailyPaylianceIngestionJob::first();

        expect($job->id)->toBeUlid()
            ->and($job->gateways_to_be_processed)->toBe(0)
            ->and($job->gateways_processed)->toBe(0)
            ->and($job->ingestion_status)->toBe(IngestionStatus::Ingesting)
            ->and($job->attempts)->toBe(1)
            ->and($job->job_date->isToday())->toBeTrue()
            ->and($job->last_attempted_at->isToday())->toBeTrue()
            ->and($job->completed_at)->toBeNull();

        Bus::assertBatchCount(0);
        Bus::assertDispatched(EndDailyPaylianceIngestionJob::class, function ($qjob) use ($job) {
            return $qjob->ingestionJob->id == $job->id;
        });
    });

    it('should create a DailyPaylianceIngestionJob and push any associated FetchDailyPaylianceIngestionJobs for any active or sandbox gateways', function () {
        $gateways = [];
        Merchant::factory()
            ->count(4)
            ->create()
            ->each(function (Merchant $merchant) use (&$gateways) {
                $gateways[] = $merchant->gateways()->save(
                    Gateway::factory()
                        ->sequence(
                            ['status' => GatewayStatus::Active],
                            ['status' => GatewayStatus::Sandbox],
                        )
                        ->make()
                );
            });

        Queue::fake();

        (new BeginDailyPaylianceIngestionJob)->handle();
        $job = DailyPaylianceIngestionJob::first();

        expect($job->id)->toBeUlid()
            ->and($job->gateways_to_be_processed)->toBe(4)
            ->and($job->gateways_processed)->toBe(0)
            ->and($job->ingestion_status)->toBe(IngestionStatus::Ingesting)
            ->and($job->attempts)->toBe(1)
            ->and($job->job_date->isToday())->toBeTrue()
            ->and($job->last_attempted_at->isToday())->toBeTrue()
            ->and($job->completed_at)->toBeNull();

        $batch = Bus::batched(fn () => true)->first();
        $jobs = $batch->jobs;

        expect($jobs->count())->toBe(4);
        expect($jobs[0]->ingestionJob->id)
            ->toBe($job->id)
            ->and($jobs[0]->gateway->id)
            ->toBe($gateways[0]->id);

        expect($jobs[1]->ingestionJob->id)
            ->toBe($job->id)
            ->and($jobs[1]->gateway->id)
            ->toBe($gateways[1]->id);

        expect($jobs[2]->ingestionJob->id)
            ->toBe($job->id)
            ->and($jobs[2]->gateway->id)
            ->toBe($gateways[2]->id);

        expect($jobs[3]->ingestionJob->id)
            ->toBe($job->id)
            ->and($jobs[3]->gateway->id)
            ->toBe($gateways[3]->id);
    });

    it('should store window_start and window_end based on the provided date and pass them to FetchDailyPaylianceIngestionJobs', function () {
        $customDate = Carbon::parse('2024-03-15T14:30:00');
        $expectedWindowStart = Carbon::parse('2024-03-15')->startOfDay();
        $expectedWindowEnd = Carbon::parse('2024-03-15')->endOfDay();

        $merchant = Merchant::factory()->create();
        $gateway = $merchant->gateways()->save(
            Gateway::factory()->active()->make()
        );

        Queue::fake();

        (new BeginDailyPaylianceIngestionJob($customDate))->handle();
        $job = DailyPaylianceIngestionJob::first();

        expect($job->job_date->toDateString())->toBe('2024-03-15')
            ->and($job->window_start->diffInSeconds($expectedWindowStart))->toBeLessThanOrEqual(1)
            ->and($job->window_end->diffInSeconds($expectedWindowEnd))->toBeLessThanOrEqual(1);

        $batch = Bus::batched(fn () => true)->first();
        $fetchJob = $batch->jobs->first();

        expect($fetchJob->windowStart->diffInSeconds($expectedWindowStart))->toBeLessThanOrEqual(1)
            ->and($fetchJob->windowEnd->diffInSeconds($expectedWindowEnd))->toBeLessThanOrEqual(1);
    });
});

collect([GatewayStatus::Active, GatewayStatus::Sandbox])->each(function ($status) {
    describe("FetchDailyPaylianceIngestionJob - {$status->value} Gateway", function () use ($status) {
        describe('When it successfully processes a gateway', function () use ($status) {
            beforeEach(function () use ($status) {
                $apiUrl = $status == GatewayStatus::Active
                    ? env('PAYLIANCE_PRODUCTION_API_URL')
                    : env('PAYLIANCE_STAGING_API_URL');

                $this->querySettlements = $this->faker->paylianceSettledTransactions(4);
                $this->queryReturns = $this->faker->paylianceReturnedTransactions(3);
                $this->merchant = Merchant::factory()->create();
                $this->gateway = $this->merchant->gateways()->save(
                    Gateway::factory()
                        ->state(['status' => $status->value])
                        ->make()
                );

                Queue::fake();
                Http::fake([
                    $apiUrl.'/api/v1/echeck/querysettlements*' => PaylianceApiFixture::mockQuerySettlementsApi([
                        [
                            'apiKey' => $this->gateway->credentials['api_key'],
                            'settlements' => $this->querySettlements,
                            'day' => Carbon::today(),
                        ],
                    ]),
                    $apiUrl.'/api/v1/echeck/queryreturns*' => PaylianceApiFixture::mockQueryReturnsApi([
                        [
                            'apiKey' => $this->gateway->credentials['api_key'],
                            'returns' => $this->queryReturns,
                            'day' => Carbon::today(),
                        ],
                    ]),
                ]);
            });

            it('should add a successful gateway job to the ingestion job', function () {
                $expectedWindowStart = Carbon::today()->startOfDay();
                $expectedWindowEnd = Carbon::today()->endOfDay();

                $ingestionJob = DailyPaylianceIngestionJob::create([
                    'gateways_to_be_processed' => 1,
                    'gateways_processed' => 0,
                    'ingestion_status' => IngestionStatus::Ingesting,
                    'attempts' => 1,
                    'job_date' => now(),
                    'last_attempted_at' => now(),
                    'completed_at' => null,
                ]);

                (new FetchDailyPaylianceIngestionJob($ingestionJob, $this->gateway))->handle();

                $gatewayJobData = $ingestionJob->gatewayJobs()->where('gateway_id', $this->gateway->id)->first();

                expect($gatewayJobData->id)->toBeUlid()
                    ->and($gatewayJobData->gateway_id)->toBe($this->gateway->id)
                    ->and($gatewayJobData->ingestion_status)->toBe(IngestionStatus::Ingested)
                    ->and($gatewayJobData->attempts)->toBe(1)
                    ->and($gatewayJobData->job_date->isToday())->toBeTrue()
                    ->and($gatewayJobData->last_attempted_at->isToday())->toBeTrue()
                    ->and($gatewayJobData->completed_at->isToday())->toBeTrue()
                    ->and($gatewayJobData->window_start->diffInSeconds($expectedWindowStart))->toBeLessThanOrEqual(1)
                    ->and($gatewayJobData->window_end->diffInSeconds($expectedWindowEnd))->toBeLessThanOrEqual(1);
            });

            it('should add all the settlement and return transactions to the gateway job with correct source', function () {
                $ingestionJob = DailyPaylianceIngestionJob::create([
                    'gateways_to_be_processed' => 1,
                    'gateways_processed' => 0,
                    'ingestion_status' => IngestionStatus::Ingesting,
                    'attempts' => 1,
                    'job_date' => now(),
                    'last_attempted_at' => now(),
                    'completed_at' => null,
                ]);

                (new FetchDailyPaylianceIngestionJob($ingestionJob, $this->gateway))->handle();

                $gatewayJobData = $ingestionJob->gatewayJobs()->where('gateway_id', $this->gateway->id)->first();
                $transactions = $gatewayJobData->transactionUpdates()->get();

                // Verify total count
                $expectedTotal = count($this->querySettlements) + count($this->queryReturns);
                expect($transactions)->toHaveCount($expectedTotal);

                // Verify settlements have correct source
                $settlementUpdates = $transactions->where('source', PaylianceSourceType::Settlement)->values();
                expect($settlementUpdates)->toHaveCount(count($this->querySettlements));
                $settlementUpdates->each(function ($update, $i) {
                    expect($update->gateway_id)->toBe($this->gateway->id)
                        ->and($update->transaction_id)->toBe($this->querySettlements[$i]['UniqueTranId'])
                        ->and($update->raw)->toEqual($this->querySettlements[$i])
                        ->and($update->source)->toBe(PaylianceSourceType::Settlement);
                });

                // Verify returns have correct source
                $returnUpdates = $transactions->where('source', PaylianceSourceType::Return)->values();
                expect($returnUpdates)->toHaveCount(count($this->queryReturns));
                $returnUpdates->each(function ($update, $i) {
                    expect($update->gateway_id)->toBe($this->gateway->id)
                        ->and($update->transaction_id)->toBe($this->queryReturns[$i]['UniqueTranId'])
                        ->and($update->raw)->toEqual($this->queryReturns[$i])
                        ->and($update->source)->toBe(PaylianceSourceType::Return);
                });
            });
        });

        describe('When it processes a gateway with a custom window', function () use ($status) {
            beforeEach(function () use ($status) {
                $apiUrl = $status == GatewayStatus::Active
                    ? env('PAYLIANCE_PRODUCTION_API_URL')
                    : env('PAYLIANCE_STAGING_API_URL');

                $this->customDate = Carbon::parse('2024-03-15');
                $this->querySettlements = $this->faker->paylianceSettledTransactions(2);
                $this->queryReturns = $this->faker->paylianceReturnedTransactions(1);
                $this->merchant = Merchant::factory()->create();
                $this->gateway = $this->merchant->gateways()->save(
                    Gateway::factory()
                        ->state(['status' => $status->value])
                        ->make()
                );

                Queue::fake();
                Http::fake([
                    $apiUrl.'/api/v1/echeck/querysettlements*' => PaylianceApiFixture::mockQuerySettlementsApi([
                        [
                            'apiKey' => $this->gateway->credentials['api_key'],
                            'settlements' => $this->querySettlements,
                            'day' => $this->customDate,
                        ],
                    ]),
                    $apiUrl.'/api/v1/echeck/queryreturns*' => PaylianceApiFixture::mockQueryReturnsApi([
                        [
                            'apiKey' => $this->gateway->credentials['api_key'],
                            'returns' => $this->queryReturns,
                            'day' => $this->customDate,
                        ],
                    ]),
                ]);
            });

            it('should fetch transactions using the custom window dates', function () {
                $customWindowStart = $this->customDate->copy()->startOfDay();
                $customWindowEnd = $this->customDate->copy()->endOfDay();

                $ingestionJob = DailyPaylianceIngestionJob::create([
                    'gateways_to_be_processed' => 1,
                    'gateways_processed' => 0,
                    'ingestion_status' => IngestionStatus::Ingesting,
                    'attempts' => 1,
                    'job_date' => $this->customDate,
                    'window_start' => $customWindowStart,
                    'window_end' => $customWindowEnd,
                    'last_attempted_at' => now(),
                    'completed_at' => null,
                ]);

                (new FetchDailyPaylianceIngestionJob($ingestionJob, $this->gateway, $customWindowStart, $customWindowEnd))->handle();

                $gatewayJobData = $ingestionJob->gatewayJobs()->where('gateway_id', $this->gateway->id)->first();
                $transactions = $gatewayJobData->transactionUpdates()->get();

                $expectedTotal = count($this->querySettlements) + count($this->queryReturns);
                expect($transactions)->toHaveCount($expectedTotal);

                // Verify source is correctly set
                expect($transactions->where('source', PaylianceSourceType::Settlement))->toHaveCount(count($this->querySettlements));
                expect($transactions->where('source', PaylianceSourceType::Return))->toHaveCount(count($this->queryReturns));
            });
        });

        describe('When it fails to process a gateway\'s settlements', function () use ($status) {
            beforeEach(function () use ($status) {
                $apiUrl = $status == GatewayStatus::Active
                    ? env('PAYLIANCE_PRODUCTION_API_URL')
                    : env('PAYLIANCE_STAGING_API_URL');

                $this->merchant = Merchant::factory()->create();
                $this->gateway = $this->merchant->gateways()->save(
                    Gateway::factory()
                        ->state(['status' => $status->value])
                        ->make()
                );

                Queue::fake();
                Http::fake([
                    $apiUrl.'/api/v1/echeck/querysettlements*' => Http::response([], HttpStatus::HTTP_INTERNAL_SERVER_ERROR),
                ]);
            });

            it('should add a failed gateway job to the ingestion job', function () {
                $ingestionJob = DailyPaylianceIngestionJob::create([
                    'gateways_to_be_processed' => 1,
                    'gateways_processed' => 0,
                    'ingestion_status' => IngestionStatus::Ingesting,
                    'attempts' => 1,
                    'job_date' => now(),
                    'last_attempted_at' => now(),
                    'completed_at' => null,
                ]);

                $fetchJob = new FetchDailyPaylianceIngestionJob($ingestionJob, $this->gateway);
                expect(fn () => $fetchJob->handle())->toThrow(Exception::class);

                $gatewayJobData = $ingestionJob->gatewayJobs()->where('gateway_id', $this->gateway->id)->first();

                expect($gatewayJobData->id)->toBeUlid()
                    ->and($gatewayJobData->gateway_id)->toBe($this->gateway->id)
                    ->and($gatewayJobData->ingestion_status)->toBe(IngestionStatus::Failed)
                    ->and($gatewayJobData->attempts)->toBe(1)
                    ->and($gatewayJobData->job_date->isToday())->toBeTrue()
                    ->and($gatewayJobData->last_attempted_at->isToday())->toBeTrue()
                    ->and($gatewayJobData->completed_at)->toBeNull();
            });

            it('should not add any transactions to the gateway job', function () {
                $ingestionJob = DailyPaylianceIngestionJob::create([
                    'gateways_to_be_processed' => 1,
                    'gateways_processed' => 0,
                    'ingestion_status' => IngestionStatus::Ingesting,
                    'attempts' => 1,
                    'job_date' => now(),
                    'last_attempted_at' => now(),
                    'completed_at' => null,
                ]);

                $fetchJob = new FetchDailyPaylianceIngestionJob($ingestionJob, $this->gateway);
                expect(fn () => $fetchJob->handle())->toThrow(Exception::class);

                $gatewayJobData = $ingestionJob->gatewayJobs()->where('gateway_id', $this->gateway->id)->first();
                $transactions = $gatewayJobData->transactionUpdates()->get()->toArray();

                expect($transactions)->toBeEmpty();
            });
        });

        describe('When it fails to process a gateway\'s returns', function () use ($status) {
            beforeEach(function () use ($status) {
                $apiUrl = $status == GatewayStatus::Active
                    ? env('PAYLIANCE_PRODUCTION_API_URL')
                    : env('PAYLIANCE_STAGING_API_URL');

                $this->merchant = Merchant::factory()->create();
                $this->gateway = $this->merchant->gateways()->save(
                    Gateway::factory()
                        ->state(['status' => $status->value])
                        ->make()
                );

                Queue::fake();
                Http::fake([
                    $apiUrl.'/api/v1/echeck/querysettlements*' => Http::response(['successful' => true, 'Settlements' => [fake()->paylianceSettledTransaction()], 'PageId' => null], HttpStatus::HTTP_OK),
                    $apiUrl.'/api/v1/echeck/queryreturns*' => Http::response([], HttpStatus::HTTP_INTERNAL_SERVER_ERROR),
                ]);
            });

            it('should add a failed gateway job to the ingestion job', function () {
                $ingestionJob = DailyPaylianceIngestionJob::create([
                    'gateways_to_be_processed' => 1,
                    'gateways_processed' => 0,
                    'ingestion_status' => IngestionStatus::Ingesting,
                    'attempts' => 1,
                    'job_date' => now(),
                    'last_attempted_at' => now(),
                    'completed_at' => null,
                ]);

                $fetchJob = new FetchDailyPaylianceIngestionJob($ingestionJob, $this->gateway);
                expect(fn () => $fetchJob->handle())->toThrow(Exception::class);

                $gatewayJobData = $ingestionJob->gatewayJobs()->where('gateway_id', $this->gateway->id)->first();

                expect($gatewayJobData->id)->toBeUlid()
                    ->and($gatewayJobData->gateway_id)->toBe($this->gateway->id)
                    ->and($gatewayJobData->ingestion_status)->toBe(IngestionStatus::Failed)
                    ->and($gatewayJobData->attempts)->toBe(1)
                    ->and($gatewayJobData->job_date->isToday())->toBeTrue()
                    ->and($gatewayJobData->last_attempted_at->isToday())->toBeTrue()
                    ->and($gatewayJobData->completed_at)->toBeNull();
            });

            it('should not add any transactions to the gateway job', function () {
                $ingestionJob = DailyPaylianceIngestionJob::create([
                    'gateways_to_be_processed' => 1,
                    'gateways_processed' => 0,
                    'ingestion_status' => IngestionStatus::Ingesting,
                    'attempts' => 1,
                    'job_date' => now(),
                    'last_attempted_at' => now(),
                    'completed_at' => null,
                ]);

                $fetchJob = new FetchDailyPaylianceIngestionJob($ingestionJob, $this->gateway);
                expect(fn () => $fetchJob->handle())->toThrow(Exception::class);

                $gatewayJobData = $ingestionJob->gatewayJobs()->where('gateway_id', $this->gateway->id)->first();
                $transactions = $gatewayJobData->transactionUpdates()->get()->toArray();

                expect($transactions)->toBeEmpty();
            });
        });
    });
});

describe('FetchDailyPaylianceIngestionJob - Retry Behavior', function () {
    beforeEach(function () {
        $apiUrl = env('PAYLIANCE_PRODUCTION_API_URL');

        $this->querySettlements = $this->faker->paylianceSettledTransactions(2);
        $this->queryReturns = $this->faker->paylianceReturnedTransactions(2);

        $this->merchant = Merchant::factory()->create();
        $this->gateway = $this->merchant->gateways()->save(
            Gateway::factory()->active()->make()
        );

        // First settlements call fails, second call succeeds
        Http::fake([
            $apiUrl.'/api/v1/echeck/querysettlements*' => Http::sequence()
                ->push([], 500)
                ->push(['successful' => true, 'Settlements' => $this->querySettlements, 'PageId' => null], 200),
            $apiUrl.'/api/v1/echeck/queryreturns*' => PaylianceApiFixture::mockQueryReturnsApi([
                [
                    'apiKey' => $this->gateway->credentials['api_key'],
                    'returns' => $this->queryReturns,
                    'day' => Carbon::today(),
                ],
            ]),
        ]);
    });

    it('should update existing gateway job on retry instead of creating a duplicate', function () {
        $ingestionJob = DailyPaylianceIngestionJob::create([
            'gateways_to_be_processed' => 1,
            'gateways_processed' => 0,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => now(),
            'last_attempted_at' => now(),
            'completed_at' => null,
        ]);

        // First attempt - should fail
        $fetchJob = new FetchDailyPaylianceIngestionJob($ingestionJob, $this->gateway);
        expect(fn () => $fetchJob->handle())->toThrow(Exception::class);

        // Verify gateway job was created and marked as failed
        $gatewayJobsAfterFirstAttempt = $ingestionJob->gatewayJobs()->get();
        expect($gatewayJobsAfterFirstAttempt)->toHaveCount(1);
        expect($gatewayJobsAfterFirstAttempt->first()->ingestion_status)->toBe(IngestionStatus::Failed);

        // Second attempt (retry) - should succeed
        $retryJob = new FetchDailyPaylianceIngestionJob($ingestionJob->fresh(), $this->gateway);
        $retryJob->handle();

        // Verify still only 1 gateway job exists (updateOrCreate worked)
        $gatewayJobsAfterRetry = $ingestionJob->gatewayJobs()->get();
        expect($gatewayJobsAfterRetry)->toHaveCount(1);

        // Verify the gateway job is now successful
        $gatewayJob = $gatewayJobsAfterRetry->first();
        expect($gatewayJob->ingestion_status)->toBe(IngestionStatus::Ingested)
            ->and($gatewayJob->completed_at)->not->toBeNull();

        // Verify transactions were saved
        $transactions = $gatewayJob->transactionUpdates()->get();
        $expectedCount = count($this->querySettlements) + count($this->queryReturns);
        expect($transactions)->toHaveCount($expectedCount);
    });

});

describe('FetchDailyPaylianceIngestionJob - Unsuccessful API Response', function () {
    beforeEach(function () {
        $this->apiUrl = env('PAYLIANCE_PRODUCTION_API_URL');
        $this->merchant = Merchant::factory()->create();
        $this->gateway = $this->merchant->gateways()->save(Gateway::factory()->active()->make());

        Queue::fake();
    });

    it('should fail when querysettlements returns successful: false', function () {
        Http::fake([
            $this->apiUrl.'/api/v1/echeck/querysettlements*' => Http::response([
                'successful' => false,
                'message' => 'Invalid date range specified',
            ], HttpStatus::HTTP_OK),
        ]);

        $ingestionJob = DailyPaylianceIngestionJob::create([
            'gateways_to_be_processed' => 1,
            'gateways_processed' => 0,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => now(),
            'last_attempted_at' => now(),
            'completed_at' => null,
        ]);

        $fetchJob = new FetchDailyPaylianceIngestionJob($ingestionJob, $this->gateway);

        expect(fn () => $fetchJob->handle())
            ->toThrow(Exception::class, 'Invalid date range specified');

        $gatewayJobData = $ingestionJob->gatewayJobs()->where('gateway_id', $this->gateway->id)->first();
        expect($gatewayJobData->ingestion_status)->toBe(IngestionStatus::Failed);
    });

    it('should fail when queryreturns returns successful: false', function () {
        Http::fake([
            $this->apiUrl.'/api/v1/echeck/querysettlements*' => Http::response([
                'successful' => true,
                'Settlements' => [],
                'PageId' => null,
            ], HttpStatus::HTTP_OK),
            $this->apiUrl.'/api/v1/echeck/queryreturns*' => Http::response([
                'successful' => false,
                'message' => 'Authentication token expired',
            ], HttpStatus::HTTP_OK),
        ]);

        $ingestionJob = DailyPaylianceIngestionJob::create([
            'gateways_to_be_processed' => 1,
            'gateways_processed' => 0,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => now(),
            'last_attempted_at' => now(),
            'completed_at' => null,
        ]);

        $fetchJob = new FetchDailyPaylianceIngestionJob($ingestionJob, $this->gateway);

        expect(fn () => $fetchJob->handle())
            ->toThrow(Exception::class, 'Authentication token expired');

        $gatewayJobData = $ingestionJob->gatewayJobs()->where('gateway_id', $this->gateway->id)->first();
        expect($gatewayJobData->ingestion_status)->toBe(IngestionStatus::Failed);
    });

    it('should use generic message when querysettlements successful is false but message is missing', function () {
        Http::fake([
            $this->apiUrl.'/api/v1/echeck/querysettlements*' => Http::response([
                'successful' => false,
            ], HttpStatus::HTTP_OK),
        ]);

        $ingestionJob = DailyPaylianceIngestionJob::create([
            'gateways_to_be_processed' => 1,
            'gateways_processed' => 0,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => now(),
            'last_attempted_at' => now(),
            'completed_at' => null,
        ]);

        $fetchJob = new FetchDailyPaylianceIngestionJob($ingestionJob, $this->gateway);

        expect(fn () => $fetchJob->handle())
            ->toThrow(Exception::class, 'Payliance API returned unsuccessful response');
    });

    it('should use generic message when queryreturns successful is false but message is missing', function () {
        Http::fake([
            $this->apiUrl.'/api/v1/echeck/querysettlements*' => Http::response([
                'successful' => true,
                'Settlements' => [],
                'PageId' => null,
            ], HttpStatus::HTTP_OK),
            $this->apiUrl.'/api/v1/echeck/queryreturns*' => Http::response([
                'successful' => false,
            ], HttpStatus::HTTP_OK),
        ]);

        $ingestionJob = DailyPaylianceIngestionJob::create([
            'gateways_to_be_processed' => 1,
            'gateways_processed' => 0,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => now(),
            'last_attempted_at' => now(),
            'completed_at' => null,
        ]);

        $fetchJob = new FetchDailyPaylianceIngestionJob($ingestionJob, $this->gateway);

        expect(fn () => $fetchJob->handle())
            ->toThrow(Exception::class, 'Payliance API returned unsuccessful response');
    });
});

describe('FetchDailyPaylianceIngestionJob - Failure Handling', function () {
    beforeEach(function () {
        $this->merchant = Merchant::factory()->create();
        $this->gateway = $this->merchant->gateways()->save(Gateway::factory()->active()->make());

        $this->ingestionJob = DailyPaylianceIngestionJob::create([
            'gateways_to_be_processed' => 1,
            'gateways_processed' => 0,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => now(),
            'last_attempted_at' => now(),
            'completed_at' => null,
        ]);

        $this->gatewayJob = DailyPaylianceGatewayIngestionJob::factory()
            ->forIngestionJob($this->ingestionJob)
            ->forGateway($this->gateway)
            ->create();
    });

    it('should mark gateway job as Failed when the job permanently fails', function () {
        $fetchJob = new FetchDailyPaylianceIngestionJob(
            $this->ingestionJob,
            $this->gateway
        );

        // Simulate permanent job failure
        $fetchJob->failed(new \Exception('API unavailable after all retries'));

        $this->gatewayJob->refresh();

        expect($this->gatewayJob->ingestion_status)->toBe(IngestionStatus::Failed);
    });
});

describe('EndDailyPaylianceIngestionJob', function () {
    it('should complete the DailyPaylianceIngestionJob and set counts when no gateways', function () {
        $ingestionJob = DailyPaylianceIngestionJob::create([
            'gateways_to_be_processed' => 0,
            'gateways_processed' => 0,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => now(),
            'last_attempted_at' => now(),
            'completed_at' => null,
        ]);

        (new EndDailyPaylianceIngestionJob($ingestionJob))->handle();

        $data = $ingestionJob->fresh();
        expect($data->id)->toBeUlid()
            ->and($data->gateways_to_be_processed)->toBe(0)
            ->and($data->gateways_processed)->toBe(0)
            ->and($data->ingestion_status)->toBe(IngestionStatus::Ingested)
            ->and($data->attempts)->toBe(1)
            ->and($data->job_date->isToday())->toBeTrue()
            ->and($data->last_attempted_at->isToday())->toBeTrue()
            ->and($data->completed_at->isToday())->toBeTrue();
    });

    it('should calculate gateways_processed from gateway job statuses when all succeed', function () {
        $merchant1 = Merchant::factory()->create();
        $gateway1 = $merchant1->gateways()->save(Gateway::factory()->active()->make());

        $merchant2 = Merchant::factory()->create();
        $gateway2 = $merchant2->gateways()->save(Gateway::factory()->active()->make());

        $ingestionJob = DailyPaylianceIngestionJob::create([
            'gateways_to_be_processed' => 2,
            'gateways_processed' => 0,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => now(),
            'last_attempted_at' => now(),
            'completed_at' => null,
        ]);

        // Create gateway jobs - both completed successfully
        DailyPaylianceGatewayIngestionJob::create([
            'daily_payliance_ingestion_job_id' => $ingestionJob->id,
            'gateway_id' => $gateway1->id,
            'ingestion_status' => IngestionStatus::Ingested,
            'attempts' => 1,
            'job_date' => now()->toDateString(),
            'last_attempted_at' => now(),
            'window_start' => now()->startOfDay(),
            'window_end' => now()->endOfDay(),
        ]);

        DailyPaylianceGatewayIngestionJob::create([
            'daily_payliance_ingestion_job_id' => $ingestionJob->id,
            'gateway_id' => $gateway2->id,
            'ingestion_status' => IngestionStatus::Ingested,
            'attempts' => 1,
            'job_date' => now()->toDateString(),
            'last_attempted_at' => now(),
            'window_start' => now()->startOfDay(),
            'window_end' => now()->endOfDay(),
        ]);

        (new EndDailyPaylianceIngestionJob($ingestionJob))->handle();

        $data = $ingestionJob->fresh();
        expect($data->gateways_to_be_processed)->toBe(2)
            ->and($data->gateways_processed)->toBe(2)
            ->and($data->ingestion_status)->toBe(IngestionStatus::Ingested)
            ->and($data->completed_at->isToday())->toBeTrue();
    });

    it('should calculate gateways_processed from gateway job statuses when some fail', function () {
        $merchant1 = Merchant::factory()->create();
        $gateway1 = $merchant1->gateways()->save(Gateway::factory()->active()->make());

        $merchant2 = Merchant::factory()->create();
        $gateway2 = $merchant2->gateways()->save(Gateway::factory()->active()->make());

        $ingestionJob = DailyPaylianceIngestionJob::create([
            'gateways_to_be_processed' => 2,
            'gateways_processed' => 0,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => now(),
            'last_attempted_at' => now(),
            'completed_at' => null,
        ]);

        // Create gateway jobs - one succeeded, one failed
        DailyPaylianceGatewayIngestionJob::create([
            'daily_payliance_ingestion_job_id' => $ingestionJob->id,
            'gateway_id' => $gateway1->id,
            'ingestion_status' => IngestionStatus::Ingested,
            'attempts' => 1,
            'job_date' => now()->toDateString(),
            'last_attempted_at' => now(),
            'window_start' => now()->startOfDay(),
            'window_end' => now()->endOfDay(),
        ]);

        DailyPaylianceGatewayIngestionJob::create([
            'daily_payliance_ingestion_job_id' => $ingestionJob->id,
            'gateway_id' => $gateway2->id,
            'ingestion_status' => IngestionStatus::Failed,
            'attempts' => 1,
            'job_date' => now()->toDateString(),
            'last_attempted_at' => now(),
            'window_start' => now()->startOfDay(),
            'window_end' => now()->endOfDay(),
        ]);

        (new EndDailyPaylianceIngestionJob($ingestionJob))->handle();

        $data = $ingestionJob->fresh();
        expect($data->gateways_to_be_processed)->toBe(2)
            ->and($data->gateways_processed)->toBe(1)
            ->and($data->ingestion_status)->toBe(IngestionStatus::Ingested)
            ->and($data->completed_at->isToday())->toBeTrue();
    });

    it('should dispatch BeginDailyPaylianceSettlementJob when chainSettlement is true', function () {
        Bus::fake();

        $ingestionJob = DailyPaylianceIngestionJob::create([
            'gateways_to_be_processed' => 0,
            'gateways_processed' => 0,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => now(),
            'last_attempted_at' => now(),
            'completed_at' => null,
        ]);

        (new EndDailyPaylianceIngestionJob($ingestionJob, chainSettlement: true))->handle();

        Bus::assertDispatched(BeginDailyPaylianceSettlementJob::class, function ($job) use ($ingestionJob) {
            return $job->ingestionJob->id === $ingestionJob->id;
        });
    });

    it('should not dispatch BeginDailyPaylianceSettlementJob when chainSettlement is false', function () {
        Bus::fake();

        $ingestionJob = DailyPaylianceIngestionJob::create([
            'gateways_to_be_processed' => 0,
            'gateways_processed' => 0,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => now(),
            'last_attempted_at' => now(),
            'completed_at' => null,
        ]);

        (new EndDailyPaylianceIngestionJob($ingestionJob, chainSettlement: false))->handle();

        Bus::assertNotDispatched(BeginDailyPaylianceSettlementJob::class);
    });
});
