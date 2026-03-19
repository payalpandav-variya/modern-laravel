<?php

namespace App\Models;

use App\Enums\IngestionStatus;
use App\Enums\SettlementStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyPaylianceIngestionJob extends Model
{
    use HasFactory, HasUlids;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'daily_payliance_ingestion_jobs';

    /**
     * Disable timestamps as we use custom date fields
     * to track job progress.
     *
     * - job_date,
     * - last_attempted_at,
     * - completed_at,
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * - gateways_to_be_processed: integer
     * - gateways_processed: integer
     * - ingestion_status: string (ingesting, ingested, failed)
     * - attempts: integer
     * - job_date: date
     * - last_attempted_at: date
     * - completed_at: date | null
     *
     * @var list<string>
     */
    protected $fillable = [
        'gateways_to_be_processed',
        'gateways_processed',
        'ingestion_status',
        'settlement_status',
        'gateways_to_settle',
        'gateways_settled',
        'attempts',
        'job_date',
        'window_start',
        'window_end',
        'last_attempted_at',
        'completed_at',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * - job_date: date
     * - last_attempted_at: date
     * - completed_at: date
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'job_date' => 'datetime',
            'window_start' => 'datetime',
            'window_end' => 'datetime',
            'last_attempted_at' => 'datetime',
            'completed_at' => 'datetime',
            'ingestion_status' => IngestionStatus::class,
            'settlement_status' => SettlementStatus::class,
        ];
    }

    /**
     * Get the gateway ingestion jobs associated with this daily ingestion job.
     *
     * This defines a one-to-many relationship where a daily ingestion job
     * fetches data for many gateways.
     *
     * @return HasMany<DailyPaylianceGatewayIngestionJob> A Laravel HasMany relationship instance
     *                                                    representing the link between ingestion jobs and gateways.
     */
    public function gatewayJobs(): HasMany
    {
        return $this->hasMany(DailyPaylianceGatewayIngestionJob::class, 'daily_payliance_ingestion_job_id');
    }
}
