<?php

namespace App\Models;

use App\Enums\PaylianceSourceType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DailyPaylianceTransactionUpdate extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'daily_payliance_gateway_ingestion_job_id',
        'gateway_id',
        'transaction_id',
        'source',
        'raw',
    ];

    protected $casts = [
        'raw' => 'array',
        'source' => PaylianceSourceType::class,
    ];

    public static function fromRawTransactions(Gateway $gateway, DailyPaylianceGatewayIngestionJob $job, array $rawTransactions, PaylianceSourceType $source): array
    {
        return collect($rawTransactions)->map(function ($item) use ($gateway, $job, $source) {
            return new self([
                'gateway_id' => $gateway->id,
                'transaction_id' => $item['UniqueTranId'],
                'daily_payliance_gateway_ingestion_job_id' => $job->id,
                'source' => $source,
                'raw' => $item,
            ]);
        })->toArray();
    }
}
