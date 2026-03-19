<?php

namespace App\Enums;

/**
 * Grant all permissions, i.e. keys to the kingdom.
 *
 * @property string ALL - Grant all permissions, i.e. the keys to the kingdom.
 * @property string LIST_MERCHANTS - Grant the permission to list merchants.
 * @property string CREATE_CUSTOMER - Grant the permission to create customers.
 * @property string LIST_CUSTOMERS - Grant the permission to list customers.
 * @property string SHOW_CUSTOMER - Grant the permission to view a specific customer.
 * @property string CREATE_PAYMENT_METHOD - Grant the permission to create a payment method.
 * @property string LIST_PAYMENT_METHODS - Grant the permission to list payment methods.
 * @property string SHOW_PAYMENT_METHOD - Grant the permission to view a specific payment method.
 * @property string DELETE_PAYMENT_METHOD - Grant the permission to delete a payment method.
 * @property string CREATE_TRANSACTION - Grant the permission to create transactions.
 * @property string UPDATE_MERCHANT - Grant the permission to update a merchant.
 */
enum ApiKeyPermissions: string
{
    case ALL = '*';
    case LIST_MERCHANTS = 'merchant.list';
    case CREATE_CUSTOMER = 'customer.create';
    case LIST_CUSTOMERS = 'customer.list';
    case SHOW_CUSTOMER = 'customer.show';
    case CREATE_PAYMENT_METHOD = 'payment_method.create';
    case CREATE_TRANSACTION = 'transaction.create';
    case LIST_PAYMENT_METHODS = 'payment_method.list';
    case UPDATE_MERCHANT = 'merchant.update';
    case SHOW_PAYMENT_METHOD = 'payment_method.show';
    case DELETE_PAYMENT_METHOD = 'payment_method.delete';

    case SHOW_TRANSACTION = 'transaction.show';
    case LIST_TRANSACTIONS = 'transaction.list';
}
