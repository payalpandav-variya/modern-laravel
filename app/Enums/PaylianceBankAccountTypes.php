<?php

namespace App\Enums;

use App\Models\Transaction;
use App\Traits\EnumValues;

/**
 * Enum representing different types of bank accounts.
 *
 * @property string PersonalChecking - Personal Checking account type.
 * @property string PersonalSavings - Personal Savings account type.
 * @property string BusinessChecking - Business Checking account type.
 * @property string BusinessSavings - Business Savings account type.
 *
 * @enum string
 */
enum PaylianceBankAccountTypes: string
{
    use EnumValues;

    case PersonalChecking = 'Personal Checking';
    case PersonalSavings = 'Personal Saving';
    case BusinessChecking = 'Business Checking';
    case BusinessSavings = 'Business Saving';

    /**
     * Get the appropriate PaylianceBankAccountTypes enum case for a given transaction.
     *
     * @param  Transaction  $transaction  The transaction for which to determine the account type.
     * @return PaylianceBankAccountTypes The corresponding PaylianceBankAccountTypes enum case.
     */
    public static function forTransaction(Transaction $transaction): self
    {
        if ($transaction->customer->type == CustomerType::Business->value && $transaction->paymentMethod->account_type == AccountType::Savings->value) {
            return self::BusinessSavings;
        } elseif ($transaction->customer->type == CustomerType::Business->value && $transaction->paymentMethod->account_type == AccountType::Checking->value) {
            return self::BusinessChecking;
        } elseif ($transaction->customer->type == CustomerType::Individual->value && $transaction->paymentMethod->account_type == AccountType::Savings->value) {
            return self::PersonalSavings;
        } else {
            return self::PersonalChecking;
        }
    }
}
