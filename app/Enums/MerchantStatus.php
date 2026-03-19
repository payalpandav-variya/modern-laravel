<?php

namespace App\Enums;

use App\Traits\EnumValues;

/**
 * Enum MerchantStatus
 *
 * @enum string
 */
enum MerchantStatus: string
{
    use EnumValues;

    case Active = 'Active';
    case Inactive = 'Inactive';
    case Test = 'Test';
    case Suspended = 'Suspended';
    case Cancelled = 'Cancelled';
}
