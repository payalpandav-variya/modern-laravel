<?php

namespace Database\Factories;

use App\Enums\IngestionStatus;
use App\Enums\SettlementStatus;
use App\Models\DailyPaylianceGatewayIngestionJob;
use App\Models\DailyPaylianceIngestionJob;
use App\Models\Gateway;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyPaylianceGatewayIngestionJob>
 */
class DailyPaylianceGatewayIngestionJobFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Creates a gateway ingestion job in the ingested state,
     * ready for settlement processing. Requires a gateway_id and
     * daily_payliance_ingestion_job_id to be set via for() or state().
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ingestion_status' => IngestionStatus::Ingested,
            'attempts' => 1,
            'job_date' => now()->toDateString(),
            'last_attempted_at' => now(),
            'window_start' => now()->startOfDay(),
            'window_end' => now()->endOfDay(),
        ];
    }

    /**
     * Set the job to ingesting status.
     */
    public function ingesting(): static
    {
        return $this->state(fn (array $attributes) => [
            'ingestion_status' => IngestionStatus::Ingesting,
            'completed_at' => null,
        ]);
    }

    /**
     * Set the job to ingested status.
     */
    public function ingested(): static
    {
        return $this->state(fn (array $attributes) => [
            'ingestion_status' => IngestionStatus::Ingested,
        ]);
    }

    /**
     * Set the settlement status to settled.
     */
    public function settlementSettled(): static
    {
        return $this->state(fn (array $attributes) => [
            'settlement_status' => SettlementStatus::Settled,
        ]);
    }

    /**
     * Set the settlement status to failed.
     */
    public function settlementFailed(): static
    {
        return $this->state(fn (array $attributes) => [
            'settlement_status' => SettlementStatus::Failed,
        ]);
    }

    /**
     * Associate with a specific gateway.
     */
    public function forGateway(Gateway $gateway): static
    {
        return $this->state(fn (array $attributes) => [
            'gateway_id' => $gateway->id,
        ]);
    }

    /**
     * Associate with a specific ingestion job.
     */
    public function forIngestionJob(DailyPaylianceIngestionJob $ingestionJob): static
    {
        return $this->state(fn (array $attributes) => [
            'daily_payliance_ingestion_job_id' => $ingestionJob->id,
        ]);
    }
}
