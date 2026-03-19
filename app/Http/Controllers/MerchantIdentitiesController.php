<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use App\Models\MerchantUser;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Controller for managing associations between merchants and users.
 */
class MerchantIdentitiesController extends Controller
{
    /**
     * Creates an association between a merchant and a user
     * so that the user can interact with the merchant e.g. create customers.
     */
    public function create(): JsonResponse
    {
        $validated = request()->validate([
            'merchant_id' => 'required|exists:merchants,id',
            'user_id' => 'required|exists:users,id',
        ]);

        $merchant = Merchant::findOrFail($validated['merchant_id']);
        $user = User::findOrFail($validated['user_id']);

        MerchantUser::firstOrCreate([
            'merchant_id' => $merchant->id,
            'user_id' => $user->id,
        ]);

        return response()->json(['data' => [
            'user' => $user->toArray(),
            'merchant' => $merchant->toArray(),
        ]]);
    }
}
