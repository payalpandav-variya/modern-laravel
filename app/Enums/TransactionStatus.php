<?php

namespace App\Enums;

use App\Traits\EnumValues;

/**
 * Enum representing supported transaction types.
 *
 * @property string Pending - A transaction that is pending and has not yet been completed.
 *
 * @enum string
 */
enum TransactionStatus: string
{
    use EnumValues;

    case Pending = 'pending';
    case Settled = 'settled';
    case Declined = 'declined';
    case Error = 'error';
    case Failed = 'failed';
    case Chargeback = 'chargeback';
    case Unknown = 'unknown';
}
