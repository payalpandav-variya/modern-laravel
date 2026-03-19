<?php

namespace App\Models;

use App\Enums\GatewayStatus;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * Represents a Merchant entity with business information and user associations.
 *
 * @property string $id The ULID identifier of the merchant.
 * @property string $client_id The unique, human-readable client ID (APG-XXXXX).
 * @property string $name The merchant name.
 * @property string $state The merchant state.
 * @property Carbon $created_at Timestamp of creation.
 * @property Carbon $updated_at Timestamp of last update.
 */
class Merchant extends Model
{
    use HasFactory, HasUlids;

    /**
     * The attributes that are mass assignable.
     *
     * Attributes:
     *   - `client_id` (string): Unique, human-readable client ID (APG-XXXXX).
     *   - `name` (string): The merchant name.
     *   - `state` (string): The merchant state (Inactive/Test/Active/Suspended/Cancelled).
     *   - `created_by` (string): Identity ID who created the record.
     *   - `updated_by` (string): Identity ID who last modified the record.
     *   - `deleted_by` (string): Identity ID who performed the soft delete operation, if applicable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'client_id',
        'name',
        'state',
    ];

    /**
     * Get the users associated with this merchant.
     *
     *  This defines a many-to-many relationship where a merchant
     *  can have multiple users (e.g., MerchantAdmins) assigned to manage it.
     *
     * @return BelongsToMany<Identity, Pivot> A Laravel BelongsToMany relationship instance
     *                                        representing the link between users and merchants.
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * Get the customers associated with this merchant.
     *
     * This defines a one-to-many relationship where a merchant
     * can have multiple customers.
     *
     * @return HasMany<Customer> A Laravel HasMany relationship instance
     *                           representing the link between merchants and customers.
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /**
     * Get the gateways associated with this merchant.
     *
     * This defines a one-to-many relationship where a merchant
     * can have multiple gateways.
     *
     * @return HasMany<Gateway> A Laravel HasMany relationship instance
     *                          representing the link between merchants and gateways.
     */
    public function gateways(): HasMany
    {
        return $this->hasMany(Gateway::class);
    }

    /**
     * Get the active or sandbox gateway associated with this merchant.
     *
     * This defines a one-to-one relationship where a merchant
     * can have one active gateway.
     *
     *
     * @return Gateway The active or sandbox Gateway instance.
     *
     * @throws \Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException if no active or sandbox gateway is found.
     */
    public function activeGateway(): Gateway
    {
        $gateway = $this
            ->gateways()
            ->whereIn('status', [GatewayStatus::Active, GatewayStatus::Sandbox])
            ->first();

        if (! $gateway) {
            throw new \Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException("This merchant doesn't support ACH");
        }

        return $gateway;
    }

    /**
     * Limits the query to merchants visible to the authenticated user.
     *
     * GlobalSuperAdmins see all merchants; MerchantAdmins see only associated ones.
     *
     * @param  Builder<Merchant>  $query  The Eloquent query builder instance.
     * @param  User  $user  The user for whom visibility is scoped.
     * @return Builder<Merchant> The modified query builder.
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user)
    {
        $query->when(
            $user->role === UserRole::MerchantAdmin->value,
            fn ($q) => $q->whereHas('users', fn ($q) => $q->where('users.id', $user->id))
        );
    }
}
