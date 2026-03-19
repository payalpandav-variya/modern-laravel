<?php

namespace App\Http\Controllers;

use App\Enums\MerchantStatus;
use App\Enums\ValidationPatterns;
use App\Models\Merchant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

/**
 * Controller for managing merchants.
 */
class MerchantsController extends Controller
{
    /**
     * Creates a new merchant.
     *
     * @return JsonResponse The newly created merchant.
     */
    public function create(): JsonResponse
    {
        $validated = request()->validate([
            'client_id' => 'required|unique:merchants,client_id|max:12|regex:/^APG-\d{5}$/',
            'name' => 'required|max:250|regex:'.ValidationPatterns::ALLOWED_CHARACTERS_FOR_NAME->value,
            'state' => ['required', Rule::enum(MerchantStatus::class)],
        ], [
            'name.regex' => 'Name can include letters, numbers, spaces, hyphens, underscores and hashes only.',
            'client_id.regex' => 'Client ID must follow the format APG-XXXXX (5 digits).',
        ]);

        return response()->json(['data' => Merchant::create($validated)], HttpStatus::HTTP_CREATED);
    }

    /**
     * Lists all merchants.
     *
     * @param  Request  $request  The HTTP request containing query parameters.
     * @return LengthAwarePaginator A paginated collection of merchants.
     */
    public function index(Request $request): LengthAwarePaginator
    {
        $request->validate(['page' => ['integer', 'min:1']]);

        $merchants = Merchant::visibleTo(auth('sanctum')->user());

        return $merchants->latest()->paginate(25);
    }

    /**
     * Shows a specific merchant.
     *
     * @param  Merchant  $merchant  The merchant to be shown, resolved via route model binding.
     * @return JsonResponse The specified merchant.
     */
    public function show(Merchant $merchant): JsonResponse
    {
        return response()->json(['data' => $merchant]);
    }

    /**
     * Updates an existing merchant.
     *
     * @param  Merchant  $merchant  The merchant to update.
     * @return JsonResponse The updated merchant.
     */
    public function update(Merchant $merchant): JsonResponse
    {
        $validated = request()->validate([
            'client_id' => [
                'sometimes',
                'max:12',
                'regex:/^APG-\d{5}$/',
                Rule::unique('merchants', 'client_id')->ignore($merchant->id),
            ],
            'name' => 'sometimes|string|max:250|regex:'.ValidationPatterns::ALLOWED_CHARACTERS_FOR_NAME->value,
            'state' => ['sometimes', Rule::enum(MerchantStatus::class)],
        ], [
            'name.regex' => 'Name can include letters, numbers, spaces, hyphens, underscores and hashes only.',
            'client_id.regex' => 'Client ID must follow the format APG-XXXXX (5 digits).',
        ]);

        $merchant->update($validated);

        return response()->json(['data' => $merchant->refresh()], HttpStatus::HTTP_OK);
    }
}
