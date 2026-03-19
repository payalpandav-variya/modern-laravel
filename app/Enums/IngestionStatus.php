<?php

namespace App\Enums;

use App\Traits\EnumValues;

/**
 * Enum representing the ingestion status for Payliance jobs.
 *
 * @property string Ingesting - The job is actively ingesting transaction data.
 * @property string Ingested - The job has completed ingestion.
 * @property string Failed - The job failed to ingest data.
 *
 * @enum string
 */
enum IngestionStatus: string
{
    use EnumValues;

    case Ingesting = 'ingesting';
    case Ingested = 'ingested';
    case Failed = 'failed';
}
