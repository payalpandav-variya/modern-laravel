<?php

namespace App\Enums;

use App\Traits\EnumValues;

/**
 * Enum representing supported payment status for gateways.
 *
 * @property string Active - The gateway is active and can be used for processing payments.
 * @property string Inactive - The gateway is inactive and cannot be used for processing payments.
 * @property string Sandbox - The gateway is in sandbox mode for testing purposes.
 *
 * @enum string
 */
enum GatewayStatus: string
{
    use EnumValues;

    case Active = 'Active';
    case Inactive = 'Inactive';
    case Sandbox = 'Sandbox';

    /**
     * Get the statuses considered "active" (i.e., Active and Sandbox).
     *
     * @return array<int, string> The active statuses.
     */
    public static function activeStatuses(): array
    {
        return [self::Active->value, self::Sandbox->value];
    }

    /**
     * Check if a given status is considered active.
     *
     * @param  string  $status  The status to check.
     * @return bool True if the status is active, false otherwise.
     */
    public static function isActive($status): bool
    {
        return in_array($status, self::activeStatuses());
    }
}
