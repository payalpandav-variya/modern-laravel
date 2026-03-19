<?php

namespace App\Enums;

/**
 * Enum representing the various API routes in the application.
 */
enum ApiRoutes: string
{
    /**
     * The name for the health endpoint.
     */
    case HEALTH = 'health';

    /**
     * The name for the user endpoint that fetches the user of the authenticated user.
     */
    case USER = 'user.index';

    /**
     * The name for the endpoint for interacting with users.
     */
    case USERS = 'users.create';

    /**
     * The name for the endpoint for interacting with merchants.
     */
    case CREATE_MERCHANT = 'merchants.create';

    /**
     * The name for the endpoint for listing merchants.
     */
    case LIST_MERCHANTS = 'merchants.list';

    /**
     * The name for the endpoint for updating merchant.
     */
    case UPDATE_MERCHANT = 'merchant.update';

    /**
     * The name for the endpoint for getting a specific merchant.
     */
    case SHOW_MERCHANT = 'merchants.show';

    /**
     * The name for the endpoint for associating users with merchants.
     */
    case MERCHANT_USERS = 'merchants.users.create';

    /**
     * The name for the endpoint for creating customers.
     */
    case CREATE_CUSTOMER = 'customers.create';

    /**
     * The name for the endpoint for listing customers.
     */
    case LIST_CUSTOMERS = 'customers.list';

    /**
     * The name for the endpoint for getting a specific customer.
     */
    case SHOW_CUSTOMER = 'customers.show';

    /**
     * The name for the endpoint for listing gateways.
     */
    case LIST_GATEWAYS = 'gateways.list';

    /**
     * The name for the endpoint for creating gateway.
     */
    case CREATE_GATEWAY = 'gateways.create';

    /**
     * The name for the endpoint for getting a specific gateway.
     */
    case SHOW_GATEWAY = 'gateways.show';

    /**
     * The name for the endpoint for delete a specific gateway.
     */
    case DELETE_GATEWAY = 'gateways.delete';

    /**
     * The name for the endpoint for updating a specific gateway.
     */
    case UPDATE_GATEWAY = 'gateways.update';

    /**
     * The name for the endpoint for creating payment methods.
     */
    case CREATE_PAYMENT_METHOD = 'payment_methods.create';

    /**
     * The name for the endpoint for listing payment methods.
     */
    case LIST_PAYMENT_METHODS = 'payment_methods.list';

    /**
     * The name for the endpoint for creating a transaction.
     */
    case CREATE_TRANSACTION = 'transactions.create';

    /**
     * The name for the endpoint for getting payment methods.
     */
    case SHOW_PAYMENT_METHOD = 'payment_methods.show';

    /**
     * The name for the endpoint for deleting payment methods.
     */
    case DELETE_PAYMENT_METHOD = 'payment_methods.delete';

    /**
     * The name for the endpoint for showing a transaction.
     */
    case SHOW_TRANSACTION = 'transactions.show';

    /**
     * The name for the endpoint for listing transaction.
     */
    case LIST_TRANSACTIONS = 'transactions.list';
}
