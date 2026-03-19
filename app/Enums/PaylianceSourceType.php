<?php

namespace App\Enums;

use App\Traits\EnumValues;

/**
 * Enum representing Payliance settlement source types.
 *
 * These values indicate whether a transaction update came from
 * the settlement feed or the returns feed.
 */
enum PaylianceSourceType: string
{
    use EnumValues;

    case Settlement = 'settlement';
    case Return = 'return';
}
