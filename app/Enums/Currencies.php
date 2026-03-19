<?php

namespace App\Enums;

use App\Traits\EnumValues;

/**
 * Enum representing supported currencies.
 *
 * @property string usd - US Dollar.
 *
 * @enum string
 */
enum Currencies: string
{
    use EnumValues;

    case USD = 'usd';
}
