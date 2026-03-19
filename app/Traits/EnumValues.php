<?php

namespace App\Traits;

/**
 * A convenience trait to get the values of an enum.
 */
trait EnumValues
{
    /**
     * Get the values of the enum as an array.
     *
     * @return array<int, string> The values of the enum.
     */
    public static function values(): array
    {
        return array_column(static::cases(), 'value');
    }
}
