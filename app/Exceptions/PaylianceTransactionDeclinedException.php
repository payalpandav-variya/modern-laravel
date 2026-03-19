<?php

namespace App\Exceptions;

class PaylianceTransactionDeclinedException extends \RuntimeException
{
    public $transaction;

    public function __construct(array $transaction, string $message)
    {
        parent::__construct($message);
        $this->transaction = $transaction;
    }
}
