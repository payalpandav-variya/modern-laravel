<?php

namespace App\Enums;

use App\Traits\EnumValues;

/**
 * Enum representing supported account types.
 *
 * @property string Checking Automated Clearing House (ACH) checking account.
 * @property string Savings Automated Clearing House (ACH) savings account.
 *
 * @enum string
 */
enum AccountType: string
{
    use EnumValues;

    case Checking = 'checking';
    case Savings = 'savings';
}
