<?php

namespace App\Exceptions;

use App\Models\Gateway;
use Illuminate\Http\Client\Response;

class PaylianceTransactionStatusException extends \RuntimeException
{
    public $gateway;

    public $response;

    public function __construct(Gateway $gateway, Response $response, string $message)
    {
        $fullMessage = sprintf(
            '%s Gateway: %s | HTTP %d: %s',
            $message,
            $gateway->id,
            $response->status(),
            $response->body()
        );
        parent::__construct($fullMessage);
        $this->gateway = $gateway;
        $this->response = $response;
    }
}
