<?php

namespace App\Enums;

/**
 * Enum CustomerType
 *
 * @enum string
 */
enum CustomerType: string
{
    case Business = 'business';
    case Individual = 'individual';
}
