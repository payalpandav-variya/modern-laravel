<?php

namespace App\Enums;

/**
 * Enum representing SEC codes for ACH transactions.
 *
 * @property string PPD - Prearranged Payment and Deposit - for personal accounts.
 * @property string CCD - Corporate Credit or Debit - for business accounts.
 *
 * @enum string
 */
enum SecCodes: string
{
    case PPD = 'PPD';
    case CCD = 'CCD';
}
