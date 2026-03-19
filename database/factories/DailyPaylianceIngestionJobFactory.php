<?php

namespace Database\Factories;

use App\Enums\IngestionStatus;
use App\Enums\SettlementStatus;
use App\Models\DailyPaylianceIngestionJob;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DailyPaylianceIngestionJob>
 */
class DailyPaylianceIngestionJobFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Creates an ingestion job in the ingested state,
     * ready for settlement processing.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ingestion_status' => IngestionStatus::Ingested,
            'gateways_to_be_processed' => 1,
            'gateways_processed' => 1,
            'attempts' => 1,
            'last_attempted_at' => now(),
            'completed_at' => now(),
            'job_date' => now()->toDateString(),
        ];
    }

    /**
     * Set the job to fetching status.
     */
    public function ingesting(): static
    {
        return $this->state(fn (array $attributes) => [
            'ingestion_status' => IngestionStatus::Ingesting,
            'gateways_processed' => 0,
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
     * Set the expected gateway count.
     */
    public function withGatewayCount(int $count): static
    {
        return $this->state(fn (array $attributes) => [
            'gateways_to_be_processed' => $count,
            'gateways_processed' => $count,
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
}
