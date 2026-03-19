<?php

namespace App\Enums;

use App\Traits\EnumValues;

/**
 * Enum representing the settlement status for Payliance settlement jobs.
 *
 * @property string Settling - The job is actively processing settlement updates.
 * @property string Settled - The job has completed settlement processing.
 * @property string Failed - The job failed to process settlements.
 *
 * @enum string
 */
enum SettlementStatus: string
{
    use EnumValues;

    case Settling = 'settling';
    case Settled = 'settled';
    case Failed = 'failed';
}
