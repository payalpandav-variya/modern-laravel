<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

/**
 * Controller for managing users.
 */
class UsersController extends Controller
{
    /**
     * Get the user for the authenticated request.
     */
    public function index(): JsonResponse
    {
        return response()->json(['data' => auth('sanctum')->user()]);
    }

    /**
     * Creates a new user with the role of MerchantAdmin and returns it along with an API key.
     *
     * @return JsonResponse The newly created user and its API key.
     */
    public function create(): JsonResponse
    {
        $validated = request()->validate([
            'role' => ['required', Rule::in(UserRole::values())],
        ]);

        $user = User::create(['role' => $validated['role']]);

        $permissions = match ($validated['role']) {
            UserRole::GlobalSuperAdmin->value => User::PERMISSION_GLOBAL_SUPER_ADMIN,
            UserRole::MerchantAdmin->value => User::PERMISSION_MERCHANT_ADMIN,
        };

        $token = $user->createToken('Default', $permissions);

        return response()->json(['data' => [...$user->toArray(), 'api_key' => $token->plainTextToken]]);
    }
}
