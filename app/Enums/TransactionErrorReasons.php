<?php

namespace App\Enums;

/**
 * Enum representing reasons a transaction can be rejected by Payliance.
 *
 * @property string Declined - Payliance declined to process the transaction.
 * @property string Error - Payliance encountered an error when attempting to
 * accept the transaction.
 * @property string NetworkError - It was not possible to reach the Payliance
 * service, it might be down.
 *
 * @enum string
 */
enum TransactionErrorReasons: string
{
    case Declined = 'declined';
    case Error = 'error';
    case HttpError = 'http-error';
    case NetworkError = 'network-error';
}
