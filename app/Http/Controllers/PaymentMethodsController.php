<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentMethodRequest;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\PaymentMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

/**
 * Controller for managing payment methods associated with customers under merchants.
 */
class PaymentMethodsController extends Controller
{
    /**
     * Lists all payment methods for the specified customer and merchant.
     *
     * This method returns all payment methods belonging to the customer.
     * Sensitive fields (account_number, routing_number) are automatically hidden
     * based on the model's $hidden property.
     *
     * @param  Merchant  $merchant  The merchant under which the payment methods exist, resolved via route model binding.
     * @param  Customer  $customer  The customer whose payment methods are being retrieved, resolved via route model binding.
     * @return JsonResponse List of payment methods.
     */
    public function index(Merchant $merchant, Customer $customer): JsonResponse
    {
        return response()->json([
            'data' => $customer->paymentMethods()->latest()->get(),
        ]);
    }

    /**
     * Creates a new payment method for the specified customer and merchant.
     *
     * This method validates the request data, including payment type, account type,
     * account number, and routing number. The routing number is validated using
     * a checksum to ensure it is a valid U.S. ABA routing number.
     *
     * @param  Merchant  $merchant  The merchant under which the payment method will be created, resolved via route model binding.
     * @param  Customer  $customer  The customer to whom the payment method belongs, resolved via route model binding.
     * @return JsonResponse The newly created payment method.
     */
    public function create(PaymentMethodRequest $request, Merchant $merchant, Customer $customer): JsonResponse
    {
        $paymentMethod = $customer->paymentMethods()->create([
            ...$request->validated(),
            'merchant_id' => $merchant->id,
        ]);

        Log::info('Payment method created', [
            'merchant_id' => $merchant->id,
            'customer_id' => $customer->id,
            'payment_method' => $paymentMethod,
        ]);

        return response()->json([
            'data' => $paymentMethod,
        ], HttpStatus::HTTP_CREATED);
    }

    /**
     * Retrieves a specific payment method for the specified customer and merchant.
     *
     * The payment method must belong to both the specified customer and merchant,
     * which is automatically enforced via route model binding. Sensitive fields
     * are hidden based on the model's $hidden property.
     *
     * @param  Merchant  $merchant  The merchant under which the payment method exists.
     * @param  Customer  $customer  The customer who owns the payment method.
     * @param  PaymentMethod  $paymentMethod  The payment method to retrieve.
     * @return JsonResponse The requested payment method.
     */
    public function show(Merchant $merchant, Customer $customer, PaymentMethod $paymentMethod): JsonResponse
    {
        return response()->json([
            'data' => $paymentMethod,
        ]);
    }

    /**
     * Deletes a specific payment method for the specified customer and merchant.
     *
     * This method removes a payment method from the system. The payment method must belong
     * to both the specified customer and merchant, which is automatically enforced
     * via route model binding. Upon successful deletion, returns an empty response
     * with HTTP 204 No Content status.
     *
     * @param  Merchant  $merchant  The merchant under which the payment method exists, resolved via route model binding.
     * @param  Customer  $customer  The customer who owns the payment method, resolved via route model binding.
     * @param  PaymentMethod  $paymentMethod  The payment method to delete, resolved via route model binding with ownership validation.
     * @return Response Empty response with HTTP 204 No Content status.
     */
    public function delete(Merchant $merchant, Customer $customer, PaymentMethod $paymentMethod): Response
    {
        $paymentMethod->delete();

        Log::info('Payment method deleted', [
            'merchant_id' => $merchant->id,
            'customer_id' => $customer->id,
            'payment_method' => $paymentMethod,
        ]);

        return response()->noContent();
    }
}
