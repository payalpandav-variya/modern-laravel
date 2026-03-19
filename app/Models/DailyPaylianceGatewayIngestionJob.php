<?php

namespace App\Models;

use App\Enums\IngestionStatus;
use App\Enums\SettlementStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyPaylianceGatewayIngestionJob extends Model
{
    use HasFactory, HasUlids;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'daily_payliance_gateway_ingestion_jobs';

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
     * Get the ingestion job that owns this gateway ingestion job.
     */
    public function ingestionJob(): BelongsTo
    {
        return $this->belongsTo(DailyPaylianceIngestionJob::class, 'daily_payliance_ingestion_job_id');
    }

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

    protected $fillable = [
        'daily_payliance_ingestion_job_id',
        'gateway_id',
        'ingestion_status',
        'settlement_status',
        'attempts',
        'last_attempted_at',
        'completed_at',
        'job_date',
        'window_start',
        'window_end',
    ];

    /**
     * Get the transaction updates associated with this gateway ingestion job.
     *
     * This defines a one-to-many relationship where a gateway ingestion job
     * fetches data for many transactions.
     *
     * @return HasMany<DailyPaylianceTransactionUpdate> A Laravel HasMany relationship instance
     *                                                  representing the link between gateway ingestion jobs and transaction updates.
     */
    public function transactionUpdates(): HasMany
    {
        return $this->hasMany(DailyPaylianceTransactionUpdate::class, 'daily_payliance_gateway_ingestion_job_id');
    }

    /**
     * Mark the job as complete by setting the completed_at timestamp
     * and updating the ingestion_status to 'ingested'.
     *
     * This method updates the job's status to indicate that it has
     * finished fetching data and is ready for the next processing step.
     */
    public function markComplete(): void
    {
        $this->completed_at = now();
        $this->ingestion_status = IngestionStatus::Ingested;
        $this->save();
    }

    /**
     * Mark the job as failed by updating the ingestion_status to 'failed'.
     *
     * This method is used to indicate that the job encountered an error
     * during its execution and did not complete successfully.
     */
    public function markFailed(): void
    {
        $this->ingestion_status = IngestionStatus::Failed;
        $this->save();
    }

    /**
     * Create the data array for initializing a new DailyPaylianceGatewayIngestionJob
     * in the 'fetching' state for the specified gateway.
     *
     * @param  Gateway  $gateway  The gateway for which the job is being created.
     * @return array An associative array containing the initial data for the job.
     */
    public static function fetching(Gateway $gateway): array
    {
        return [
            'gateway_id' => $gateway->id,
            'ingestion_status' => IngestionStatus::Ingesting,
            'attempts' => 1,
            'job_date' => now(),
            'last_attempted_at' => now(),
        ];
    }
}
