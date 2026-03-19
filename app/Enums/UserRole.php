<?php

namespace App\Enums;

use App\Traits\EnumValues;

/**
 * Enum UserRole
 *
 * @enum string
 */
enum UserRole: string
{
    use EnumValues;

    case GlobalSuperAdmin = 'GlobalSuperAdmin';
    case MerchantAdmin = 'MerchantAdmin';
}
