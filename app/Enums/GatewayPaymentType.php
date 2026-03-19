<?php

namespace App\Enums;

use App\Traits\EnumValues;

/**
 * Enum representing supported payment types for gateways.
 *
 * @property string ACH - Automated Clearing House (ACH) payment type.
 *
 * @enum string
 */
enum GatewayPaymentType: string
{
    use EnumValues;

    case ACH = 'ACH';
}
