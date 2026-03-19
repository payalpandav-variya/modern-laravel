<?php

namespace Tests\Faker\Generators;

use Carbon\Carbon;
use Faker\Provider\Base;

/**
 * @class PaylianceGenerator
 *
 * A custom Faker provider for generating fake Payliance-related data
 * that would be returned via their API.
 *
 * @see https://sandbox.api.payliance.com/index.html
 */
class PaylianceGenerator extends Base
{
    /**
     * Generate a fake Payliance query transaction that is a fake of what
     * would be returned from the Payliance Query Transactions API.
     *
     * @return array - A fake Payliance transaction record as would be expected
     *               by the echeck/querytransaction api.
     */
    public function paylianceQueryTransaction()
    {
        return [
            'AuthorizationId' => $this->generator->numerify('########'),
            'ValidationStatus' => $this->generator->randomNumber(),
            'FirstName' => $this->generator->firstName(),
            'LastName' => $this->generator->lastName(),
            'IsSameDay' => false,
            'BatchSubmissionTime' => $this->generator->dateTimeThisYear()->format('Y-m-d H:i:s'),
            'UploadDate' => $this->generator->dateTimeThisYear()->format('Y-m-d'),
            'TranCode' => '00',
            'UniqueTranId' => $this->generator->bothify('########'),
            'CheckNumber' => $this->generator->numerify('########'),
            'Routing' => $this->generator->numerify('#########'),
            'BankAccountId' => $this->generator->numerify('##########'),
            'AccountNumber' => $this->generator->numerify('##########'),
            'CheckAmount' => $this->generator->randomFloat(2, 1, 1000),
            'IsVoided' => false,
        ];
    }

    /**
     * Generate multiple fake Payliance query transactions.
     *
     * @param  int  $count  - The number of fake transactions to generate.
     * @return array - An array of fake Payliance transaction records.
     */
    public function paylianceTransactions(int $count = 5): array
    {
        $transactions = [];
        for ($i = 0; $i < $count; $i++) {
            $transactions[] = $this->paylianceQueryTransaction();
        }

        return $transactions;
    }

    /**
     * Generate a fake Payliance settled transaction that is a fake of what
     * would be returned from the Payliance Settled Transactions API.
     *
     * @return array - A fake Payliance settled transaction record as would be expected
     *               by the echeck/querysettlements api.
     */
    public function paylianceSettledTransaction()
    {
        return [
            'AuthorizationId' => $this->generator->numerify('########'),
            'MerchantId' => $this->generator->numerify('########'),
            'SettleDate' => Carbon::today()->format('Y-m-d'),
            'UniqueTranId' => $this->generator->bothify('########'),
            'CheckNumber' => $this->generator->numerify('########'),
            'Routing' => $this->generator->numerify('#########'),
            'BankAccountId' => $this->generator->numerify('##########'),
            'AccountNumber' => $this->generator->numerify('##########'),
            'Amount' => $this->generator->randomFloat(2, 1, 1000),
            'NameOnAccount' => $this->generator->name(),
            'ConvenienceFee' => $this->generator->randomFloat(2, 0, 50),
        ];
    }

    /**
     * Generate multiple fake Payliance settled transactions.
     *
     * @param  int  $count  - The number of fake settled transactions to generate.
     * @return array - An array of fake Payliance settled transaction records.
     */
    public function paylianceSettledTransactions(int $count = 5): array
    {
        $transactions = [];
        for ($i = 0; $i < $count; $i++) {
            $transactions[] = $this->paylianceSettledTransaction();
        }

        return $transactions;
    }

    private const NACHA_CODES = [
        'R01' => 'Insufficient Funds',
        'R02' => 'Account Closed',
        'R03' => 'No Account/Unable to Locate Account',
        'R04' => 'Invalid Account Number',
        'R05' => 'Improper Debit to Consumer Account',
        'R06' => 'Returned per ODFI Request',
        'R07' => 'Authorization Revoked by Customer',
        'R08' => 'Payment Stopped',
        'R09' => 'Uncollected Funds',
        'R10' => 'Customer Advises Not Authorized',
    ];

    private const NOC_CODES = [
        'C01' => 'Incorrect DFI Account Number',
        'C02' => 'Incorrect Routing Number',
        'C03' => 'Incorrect Routing Number and Incorrect DFI Account Number',
        'C05' => 'Incorrect Transaction Code',
        'C06' => 'Incorrect DFI Account Number and Incorrect Transaction Code',
        'C07' => 'Incorrect Routing Number, Incorrect DFI Account Number, and Incorrect Transaction Code',
    ];

    /**
     * Generate a random NACHA return reason code.
     *
     * @return string - A NACHA return reason code (e.g., R01, R02, etc.)
     */
    public function nachaCode(): string
    {
        return $this->generator->randomElement(array_keys(self::NACHA_CODES));
    }

    /**
     * Get the description for a NACHA code, or a random description if no code provided.
     *
     * @param  string|null  $code  - Optional NACHA code to get description for
     * @return string - The NACHA description
     */
    public function nachaDescription(?string $code = null): string
    {
        if ($code !== null) {
            return self::NACHA_CODES[$code] ?? 'Unknown';
        }

        return $this->generator->randomElement(array_values(self::NACHA_CODES));
    }

    /**
     * Generate a random NOC (Notification of Change) code.
     *
     * @return string - A NOC code (e.g., C01, C02, etc.)
     */
    public function nocCode(): string
    {
        return $this->generator->randomElement(array_keys(self::NOC_CODES));
    }

    /**
     * Get the description for a NOC code, or a random description if no code provided.
     *
     * @param  string|null  $code  - Optional NOC code to get description for
     * @return string - The NOC description
     */
    public function nocDescription(?string $code = null): string
    {
        if ($code !== null) {
            return self::NOC_CODES[$code] ?? 'Unknown';
        }

        return $this->generator->randomElement(array_values(self::NOC_CODES));
    }

    /**
     * Generate a fake Payliance returned transaction that is a fake of what
     * would be returned from the Payliance Returned Transactions API.
     *
     * @return array - A fake Payliance returned transaction record as would be expected
     *               by the echeck/queryreturns api.
     */
    public function paylianceReturnedTransaction()
    {
        return [
            'AuthorizationId' => $this->generator->numerify('########'),
            'MerchantId' => $this->generator->numerify('########'),
            'DateReturned' => Carbon::today()->format('Y-m-d'),
            'UniqueTranId' => $this->generator->bothify('########'),
            'ReturnReason' => $this->nachaCode(),
            'CheckNumber' => $this->generator->numerify('########'),
            'Routing' => $this->generator->numerify('#########'),
            'BankAccountId' => $this->generator->numerify('##########'),
            'AccountNumber' => $this->generator->numerify('##########'),
            'Amount' => $this->generator->randomFloat(2, 1, 1000),
            'NameOnAccount' => $this->generator->name(),
        ];
    }

    /**
     * Generate multiple fake Payliance returned transactions.
     *
     * @param  int  $count  - The number of fake returned transactions to generate.
     * @return array - An array of fake Payliance returned transaction records.
     */
    public function paylianceReturnedTransactions(int $count = 5): array
    {
        $transactions = [];
        for ($i = 0; $i < $count; $i++) {
            $transactions[] = $this->paylianceReturnedTransaction();
        }

        return $transactions;
    }

    //
    // /**
    //  * Generate a fake Payliance account number.
    //  *
    //  * @return string
    //  */
    // public function paylianceAccountNumber()
    // {
    //     return 'PL-' . $this->generator->numerify('##########');
    // }
    //
    // /**
    //  * Generate a fake Payliance transaction ID.
    //  *
    //  * @return string
    //  */
    // public function paylianceTransactionId()
    // {
    //     return 'TX-' . strtoupper($this->generator->bothify('????-########'));
    // }
}
