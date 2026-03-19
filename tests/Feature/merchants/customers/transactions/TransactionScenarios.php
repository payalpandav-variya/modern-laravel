<?php

namespace Tests\Feature\merchants\customers\transactions;

use App\Enums\AccountType;
use App\Enums\CustomerType;
use App\Enums\GatewayStatus;
use App\Enums\PaylianceBankAccountTypes;
use App\Enums\SecCodes;
use App\Enums\TransactionType;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

class TransactionScenarios
{
    public static function roles(): Collection
    {
        return collect([
            ['role' => 'globalSuperAdmin', 'description' => 'Global Super Admin'],
            ['role' => 'merchantAdmin', 'description' => 'Merchant Admin'],
        ]);
    }

    public static function activeGateways(): Collection
    {
        return collect(
            [
                [
                    'gateway_status' => GatewayStatus::Sandbox->value,
                    'gateway_api_host' => env('PAYLIANCE_STAGING_API_URL'),
                    'gateway_api_key' => fake()->md5(),
                ],
                [
                    'gateway_status' => GatewayStatus::Active->value,
                    'gateway_api_host' => env('PAYLIANCE_PRODUCTION_API_URL'),
                    'gateway_api_key' => fake()->md5(),
                ],
            ]
        );
    }

    public static function transactions(): Collection
    {
        return collect([
            [
                'gateway_api_endpoint' => '/api/v1/echeck/credit',
                'account_type' => AccountType::Checking->value,
                'transaction_type' => TransactionType::Credit->value,
                'customer_type' => CustomerType::Business->value,
                'http_sec_code' => SecCodes::CCD->value,
                'http_account_type' => PaylianceBankAccountTypes::BusinessChecking->value,
            ],
            [
                'gateway_api_endpoint' => '/api/v1/echeck/credit',
                'account_type' => AccountType::Savings->value,
                'transaction_type' => TransactionType::Credit->value,
                'customer_type' => CustomerType::Business->value,
                'http_sec_code' => SecCodes::CCD->value,
                'http_account_type' => PaylianceBankAccountTypes::BusinessSavings->value,
            ],
            [
                'gateway_api_endpoint' => '/api/v1/echeck/credit',
                'account_type' => AccountType::Checking->value,
                'transaction_type' => TransactionType::Credit->value,
                'customer_type' => CustomerType::Individual->value,
                'http_sec_code' => SecCodes::PPD->value,
                'http_account_type' => PaylianceBankAccountTypes::PersonalChecking->value,
            ],
            [
                'gateway_api_endpoint' => '/api/v1/echeck/credit',
                'account_type' => AccountType::Savings->value,
                'transaction_type' => TransactionType::Credit->value,
                'customer_type' => CustomerType::Individual->value,
                'http_sec_code' => SecCodes::PPD->value,
                'http_account_type' => PaylianceBankAccountTypes::PersonalSavings->value,
            ],
            [
                'gateway_api_endpoint' => '/api/v1/echeck/debit',
                'account_type' => AccountType::Checking->value,
                'transaction_type' => TransactionType::Debit->value,
                'customer_type' => CustomerType::Business->value,
                'http_sec_code' => SecCodes::CCD->value,
                'http_account_type' => PaylianceBankAccountTypes::BusinessChecking->value,
            ],
            [
                'gateway_api_endpoint' => '/api/v1/echeck/debit',
                'account_type' => AccountType::Savings->value,
                'transaction_type' => TransactionType::Debit->value,
                'customer_type' => CustomerType::Business->value,
                'http_sec_code' => SecCodes::CCD->value,
                'http_account_type' => PaylianceBankAccountTypes::BusinessSavings->value,
            ],
            [
                'gateway_api_endpoint' => '/api/v1/echeck/debit',
                'account_type' => AccountType::Checking->value,
                'transaction_type' => TransactionType::Debit->value,
                'customer_type' => CustomerType::Individual->value,
                'http_sec_code' => SecCodes::PPD->value,
                'http_account_type' => PaylianceBankAccountTypes::PersonalChecking->value,
            ],
            [
                'gateway_api_endpoint' => '/api/v1/echeck/debit',
                'account_type' => AccountType::Savings->value,
                'transaction_type' => TransactionType::Debit->value,
                'customer_type' => CustomerType::Individual->value,
                'http_sec_code' => SecCodes::PPD->value,
                'http_account_type' => PaylianceBankAccountTypes::PersonalSavings->value,
            ],
        ]);
    }

    /**
     * A selection of known error scenarios as documented by Payliance.
     */
    public static function rtpDeclines(): Collection
    {
        return collect([
            ['message' => 'Account closed', 'validation_code' => 124],
            ['message' => 'Account invalid', 'validation_code' => 125],
            ['message' => 'Account blocked', 'validation_code' => 126],
            ['message' => 'Transaction not allowed on account', 'validation_code' => 127],
            ['message' => 'Deceased customer', 'validation_code' => 128],
            ['message' => 'Amount not approved', 'validation_code' => 129],
        ]);
    }

    /**
     * A selection of known error scenarios as documented by Payliance.
     */
    public static function rtpErrors(): Collection
    {
        return collect([
            ['message' => 'Configuration Error', 'validation_code' => 123],
            ['message' => 'Network Error', 'validation_code' => 134],
            ['message' => 'Network Error, status unknown', 'validation_code' => 135],
            ['message' => 'Network Error, transaction failed', 'validation_code' => 136],
            ['message' => 'Network Error, contact support', 'validation_code' => 137],
        ]);
    }

    /**
     * Payliance is not know for thorough error handling so here are some unknown error scenarios.
     */
    public static function rtpUnknowns(): Collection
    {
        return collect([
            ['message' => 'A xenomorph ate your face off', 'validation_code' => 999],
            ['message' => 'Who ya gonna call?', 'validation_code' => 1000],
        ]);
    }

    /**
     * A selection of HTTP error scenarios.
     */
    public static function httpErrors(): Collection
    {
        return collect([
            ['status_code' => Response::HTTP_BAD_REQUEST, 'message' => 'Bad Request'],
            ['status_code' => Response::HTTP_UNAUTHORIZED, 'message' => 'Unauthorized'],
            ['status_code' => Response::HTTP_FORBIDDEN, 'message' => 'Forbidden'],
            ['status_code' => Response::HTTP_INTERNAL_SERVER_ERROR, 'message' => 'Internal Server Error.'],
            ['status_code' => Response::HTTP_SERVICE_UNAVAILABLE, 'message' => 'Service Unavailable'],
        ]);
    }
}
