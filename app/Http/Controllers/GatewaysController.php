<?php

namespace App\Http\Controllers;

use App\Enums\GatewayPaymentType;
use App\Enums\GatewayStatus;
use App\Enums\ValidationPatterns;
use App\Models\Gateway;
use App\Models\Merchant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

/**
 * Controller for managing gateway associated with merchants.
 */
class GatewaysController extends Controller
{
    /**
     * Retrieves a collection of gateways for the specified merchant.
     *
     * This method supports optional filtering by payment type and status through query parameters.
     * If no filters are provided, all gateways for the merchant are returned, ordered by most recent first.
     *
     * @param  Merchant  $merchant  The merchant whose gateways are to be retrieved, resolved via route model binding.
     * @return JsonResponse The Array of gateways, optionally filtered by payment type and/or status.
     */
    public function index(Request $request, Merchant $merchant): JsonResponse
    {
        $query = $merchant->gateways();

        $paymentTypeSearch = $request->query('payment_type');
        if (! empty($paymentTypeSearch)) {
            $query->whereRaw('LOWER(payment_type) = ?', [Str::lower($paymentTypeSearch)]);
        }

        $statusSearch = $request->query('status');
        if (! empty($statusSearch)) {
            $query->whereRaw('LOWER(status) = ?', [Str::lower($statusSearch)]);
        }

        return response()->json(['data' => $query->orderBy('id', 'desc')->get()->toArray()]);
    }

    /**
     * Creates a new gateway for the specified merchant.
     *
     * Validates the request data to ensure it meets the required criteria. Most
     * validation is straightforward, except for the `status` field which has a
     * custom rule to prevent creating multiple active or sandbox gateways of the
     * same payment type for a single merchant.
     *
     * @param  Merchant  $merchant  The merchant for whom the gateway is to be created, resolved via route model binding.
     * @return JsonResponse The newly created gateway.
     */
    public function create(Request $request, Merchant $merchant): JsonResponse
    {
        $validated = $request->validate([
            'payment_type' => [
                'required',
                Rule::in(GatewayPaymentType::values()),
            ],
            'gateway_adapter' => ['required', 'string', 'max:100', 'regex:'.ValidationPatterns::ALLOWED_CHARACTERS_FOR_NAME->value],
            'credentials' => ['required', 'array'],
            'credentials.api_key' => ['required', 'string'],
            'status' => [
                'required',
                Rule::in(array_column(GatewayStatus::cases(), 'value')),
                Rule::prohibitedIf(function () use ($merchant, $request) {
                    if (! GatewayStatus::isActive($request->input('status'))) {
                        return false;
                    }

                    // Check that there isn't already an active or sandbox gateway
                    // for this payment type for the merchant.
                    return $merchant->gateways()
                        ->where('payment_type', $request->input('payment_type'))
                        ->whereIn('status', GatewayStatus::activeStatuses())
                        ->exists();
                }),
            ]], [
                'gateway_adapter.regex' => 'Gateway adapter can include letters, numbers, spaces, hyphens, underscores and hashes only.',
                'status.prohibited' => 'An active or sandbox gateway for this payment type already exists for this merchant.',
            ]);

        $gateway = $merchant->gateways()->create($validated);
        Log::info('Gateway created successfully', ['gateway' => $gateway]);

        return response()->json(['data' => $gateway], HttpStatus::HTTP_CREATED);
    }

    /**
     * Retrieves a specific gateway for the specified merchant.
     *
     * This method returns the provided Gateway instance after verifying that it
     * belongs to the specified Merchant. If the Gateway does not belong to the
     * merchant, a 404 response should be returned by route model binding.
     *
     * @param  Merchant  $merchant  The merchant whose gateway is to be retrieved, resolved via route model binding.
     * @param  Gateway  $gateway  The gateway to be retrieved, resolved via route model binding.
     * @return JsonResponse The requested gateway resource.
     */
    public function show(Merchant $merchant, Gateway $gateway): JsonResponse
    {
        return response()->json(['data' => $gateway]);
    }

    /**
     * Updates an existing gateway for the specified merchant.
     *
     * Validates the request data and updates the provided Gateway instance.
     * The same custom rule applies for the `status` field: preventing multiple
     * active or sandbox gateways of the same payment type for a single merchant.
     *
     * @param  Merchant  $merchant  The merchant whose gateway is to be updated, resolved via route model binding.
     * @param  Gateway  $gateway  The gateway to be updated, resolved via route model binding.
     * @return JsonResponse The updated gateway resource.
     */
    public function update(Request $request, Merchant $merchant, Gateway $gateway): JsonResponse
    {
        $validated = $request->validate([
            'payment_type' => [
                'sometimes',
                Rule::in(GatewayPaymentType::values()),
            ],
            'gateway_adapter' => ['sometimes', 'required', 'string', 'max:100', 'regex:'.ValidationPatterns::ALLOWED_CHARACTERS_FOR_NAME->value],
            'credentials' => ['sometimes', 'array', 'min:1'],
            'credentials.api_key' => ['sometimes', 'required', 'string'],
            'status' => [
                'sometimes',
                Rule::in(array_column(GatewayStatus::cases(), 'value')),
                Rule::prohibitedIf(function () use ($merchant, $gateway, $request) {
                    $newStatus = $request->input('status') ?? $gateway->status->value;

                    if (! GatewayStatus::isActive($newStatus)) {
                        return false;
                    }

                    // Check for existing active/sandbox gateways of the same type, excluding current gateway
                    return $merchant->gateways()
                        ->where('id', '!=', $gateway->id)
                        ->where('payment_type', $request->input('payment_type') ?? $gateway->payment_type->value)
                        ->whereIn('status', GatewayStatus::activeStatuses())
                        ->exists();
                }),
            ],
        ], [
            'gateway_adapter.regex' => 'Gateway adapter can include letters, numbers, spaces, hyphens, underscores and hashes only.',
            'status.prohibited' => 'An active or sandbox gateway for this payment type already exists for this merchant.',
        ]);

        $beforeUpdate = Arr::except($gateway->getOriginal(), 'credentials');

        $gateway->update($validated);
        Log::info('Gateway updated successfully', ['before_update' => $beforeUpdate, 'after_update' => $gateway]);

        return response()->json(['data' => $gateway]);
    }

    /**
     * Deletes a specific gateway for the specified merchant.
     *
     * This method deletes the provided Gateway instance after verifying that it
     * belongs to the specified Merchant. If the Gateway does not belong to the
     * merchant, a 404 response should be returned by route model binding.
     *
     * @param  Merchant  $merchant  The merchant whose gateway is to be deleted, resolved via route model binding.
     * @param  Gateway  $gateway  The gateway to be deleted, resolved via route model binding.
     * @return Response Return no content response.
     */
    public function delete(Merchant $merchant, Gateway $gateway): Response
    {
        $gateway->delete();

        Log::info('Gateway deleted', ['gateway' => $gateway]);

        return response()->noContent();
    }
}
