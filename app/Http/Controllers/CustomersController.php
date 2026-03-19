<?php

namespace App\Http\Controllers;

use App\Enums\CustomerType;
use App\Enums\ValidationPatterns;
use App\Models\Customer;
use App\Models\Merchant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

/**
 * Controller for managing customers associated with merchants.
 */
class CustomersController extends Controller
{
    /**
     * Allowed sorting options for customer listings.
     * - Key: Sort identifier used in requests.
     * - Value: Array containing 'column' and 'direction' for sorting.
     *
     * Values:
     * - 'id_asc': Sort by ID in ascending order.
     * - 'id_desc': Sort by ID in descending order.
     * - 'email_asc': Sort by email in ascending order.
     * - 'email_desc': Sort by email in descending order.
     * - 'last_name_asc': Sort by last name in ascending order.
     * - 'last_name_desc': Sort by last name in descending order.
     * - 'first_name_asc': Sort by first name in ascending order.
     * - 'first_name_desc': Sort by first name in descending order.
     *
     * @var array
     */
    public const ALLOWED_SORTS = [
        'id_asc' => ['column' => 'id', 'direction' => 'asc'],
        'id_desc' => ['column' => 'id', 'direction' => 'desc'],
        'email_asc' => ['column' => 'email', 'direction' => 'asc'],
        'email_desc' => ['column' => 'email', 'direction' => 'desc'],
        'last_name_asc' => ['column' => 'last_name', 'direction' => 'asc'],
        'last_name_desc' => ['column' => 'last_name', 'direction' => 'desc'],
        'first_name_asc' => ['column' => 'first_name', 'direction' => 'asc'],
        'first_name_desc' => ['column' => 'first_name', 'direction' => 'desc'],
    ];

    /**
     * Creates a new customer for the specified merchant.
     *
     * @param  Request  $request  The HTTP request.
     * @param  Merchant  $merchant  The merchant for whom the customer is to be created, resolved via route model binding.
     * @return JsonResponse The newly created customer.
     */
    public function create(Request $request, Merchant $merchant): JsonResponse
    {
        $validated = $request->validate([
            'type' => 'required|in:business,individual',
            'business_name' => [
                'nullable', 'required_if:type,'.CustomerType::Business->value, 'regex:'.ValidationPatterns::ALLOWED_CHARACTERS_FOR_NAME->value,
            ],
            'street_1' => [
                'nullable',
                'required_with:street_2,city,state_province,country,postal_code',
            ],
            'street_2' => [
                'nullable',
            ],
            'city' => [
                'nullable',
                'required_with:street_1',
            ],
            'state_province' => [
                'nullable',
                'required_with:street_1',
            ],
            'country' => [
                'nullable',
                'required_with:street_1',
            ],
            'postal_code' => [
                'nullable',
                'required_with:street_1',
            ],
            'phone' => 'nullable|regex:/^\+?[0-9][0-9\s\-\(\)]*$/|phone:LENIENT|max:20',
            'email' => [
                'nullable', 'email',
                Rule::unique('customers', 'email')->where('merchant_id', $merchant->id),
            ],
            'first_name' => 'nullable|regex:'.ValidationPatterns::ALLOWED_CHARACTERS_FOR_NAME->value,
            'last_name' => [
                'nullable', 'required_if:type,'.CustomerType::Individual->value, 'regex:'.ValidationPatterns::ALLOWED_CHARACTERS_FOR_NAME->value,
            ],
        ], [
            'first_name.regex' => 'First name can include letters, numbers, spaces, hyphens, underscores and hashes only.',
            'last_name.regex' => 'Last name can include letters, numbers, spaces, hyphens, underscores and hashes only.',
            'business_name.regex' => 'Business name can include letters, numbers, spaces, hyphens, underscores and hashes only.',
            'phone.phone' => 'The phone field must be a valid phone number.',
        ]);

        $customer = $merchant->customers()->create($validated);

        Log::info('Customer created successfully', ['customer' => [
            'id' => $customer->id,
            'merchant_id' => $customer->merchant_id,
            'type' => $customer->type,
        ]]);

        return response()->json(['data' => $customer], HttpStatus::HTTP_CREATED);
    }

    /**
     * Lists customers in pages of 25 for the specified merchant with optional filtering and sorting.
     *
     * Supports filtering by email and sorting by the predefined columns in ALLOWED_SORTS
     *
     * @param  Request  $request  The HTTP request containing query parameters.
     * @param  Merchant  $merchant  The merchant whose customers are to be listed, resolved via route model binding.
     * @return JsonResponse Paginated list of customers.
     */
    public function index(Request $request, Merchant $merchant): JsonResponse
    {
        $query = $merchant->customers();
        $order = [
            'column' => 'id',
            'direction' => 'desc',
        ];

        $search = trim(strtolower($request->query('search', '')));

        if ($search !== '') {

            $query->where(function ($q) use ($search) {
                $q->whereRaw('LOWER(first_name) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(email) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(business_name) LIKE ?', ["%{$search}%"]);
            });
        }

        $sort = $request->input('sort');
        if (isset(CustomersController::ALLOWED_SORTS[$sort])) {
            $order = CustomersController::ALLOWED_SORTS[$sort];
        }

        return response()->json($query
            ->orderBy($order['column'], $order['direction'])
            ->paginate(25));
    }

    /**
     * Retrieves a specific customer for the specified merchant.
     *
     * @param  Merchant  $merchant  The merchant whose customer is to be retrieved, resolved via route model binding.
     * @param  Customer  $customer  The customer to be retrieved, resolved via route model binding.
     * @return JsonResponse The requested customer resource.
     */
    public function show(Merchant $merchant, Customer $customer): JsonResponse
    {
        return response()->json(['data' => $customer]);
    }
}
