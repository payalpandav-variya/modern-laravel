<?php

namespace App\Enums;

use App\Traits\EnumValues;

/**
 * Enum representing supported transaction types.
 *
 * @property string Credit - A transaction that credits (adds money to) an account.
 * @property string Debit - A transaction that debits (withdraws moeny from) an account.
 *
 * @enum string
 */
enum TransactionType: string
{
    use EnumValues;

    case Credit = 'credit';
    case Debit = 'debit';
}
