<?php

namespace App\Models\GatewayAdapters;

use App\Models\Gateway;

/**
 * A class that handles requests to the Payliance Production API.
 */
class PaylianceProductionAdapter extends PaylianceAdapter
{
    /**
     * Constructs a Payliance Production Adapter pointing at the Payliance
     * production API.
     *
     * @parameter $credentials - A JSON array that must have an api_key key.
     *
     * @throws Error if process.env.PAYLIANCE_PRODUCTION_API_URL is not a valid url.
     * @throws Error if $credentials doesn't contain an api_key property.
     *
     * @returns void
     */
    public function __construct(Gateway $gateway)
    {
        parent::__construct($gateway, env('PAYLIANCE_PRODUCTION_API_URL'));
    }
}
