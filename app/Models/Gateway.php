<?php

namespace App\Models;

use App\Enums\GatewayPaymentType;
use App\Enums\GatewayStatus;
use App\Models\GatewayAdapters\PaylianceAdapter;
use App\Models\GatewayAdapters\PaylianceProductionAdapter;
use App\Models\GatewayAdapters\PaylianceStagingAdapter;
use Exception;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Represents a Gateway entity for merchant payment processing.
 *
 * @property string $id The ULID identifier of the gateway.
 * @property string $merchant_id The ULID of the merchant this gateway belongs to.
 * @property GatewayPaymentType $payment_type The payment type (ACH/EFT/Interac).
 * @property string $gateway_adapter The adapter/driver for gateway integration.
 * @property array $credentials The credentials/configuration for the gateway.
 * @property GatewayStatus $status The status of the gateway (active/inactive/sandbox).
 * @property string $created_by Identity ID who created the record.
 * @property string $updated_by Identity ID who last modified the record.
 * @property Carbon $created_at Timestamp of creation.
 * @property Carbon $updated_at Timestamp of last update.
 * @property Carbon|null $deleted_at Timestamp of soft deletion (if deleted).
 */
class Gateway extends Model
{
    use HasFactory;
    use HasUlids;
    use SoftDeletes;

    /**
     * Primary key type is string (ULID).
     *
     * @var string
     */
    protected $keyType = 'string';

    /**
     * The primary key is not auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The attributes that are mass assignable.
     *
     * Attributes:
     *   - `merchant_id` (string): ULID of the merchant.
     *   - `payment_type` (GatewayPaymentType): Payment type (ACH/EFT/Interac).
     *   - `gateway_adapter` (string): Adapter/driver for integration.
     *   - `credentials` (array): Gateway credentials/configuration.
     *   - `status` (GatewayStatus): Gateway status (active/inactive/sandbox).
     *   - `created_by` (string): Identity ID who created the record.
     *   - `updated_by` (string): Identity ID who last modified the record.
     *
     * @var list<string>
     */
    protected $fillable = [
        'merchant_id',
        'payment_type',
        'gateway_adapter',
        'credentials',
        'status',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * Attributes:
     *  - credentials: array
     *    Stores the encrypted credentials JSON.
     *
     *  - payment_type: GatewayPaymentType (enum)
     *    Casts to the GatewayPaymentType enum (e.g., ACH, EFT, Interac).
     *
     *  - status: GatewayStatus (enum)
     *    Casts to the GatewayStatus enum (Active, Sandbox, Inactive).
     *
     * @var array<string, string>
     */
    protected $casts = [
        'credentials' => 'encrypted:array',
        'payment_type' => GatewayPaymentType::class,
        'status' => GatewayStatus::class,
    ];

    /**
     * Attributes that should be hidden in API responses.
     *
     * These fields contain sensitive information that should never be exposed via API responses.
     *
     * Attributes:
     *   - `credentials` (string): The credentials; sensitive. Never returned in API responses.
     *
     * @var list<string>
     */
    protected $hidden = [
        'credentials',
    ];

    /**
     * Loads and returns the appropriate adapter for this Gateway
     * passing the credentials to it.
     *
     * If the gateway is in sandbox mode then returns a PaylianceStagingAdapter
     * else returns a PaylianceProductionAdapter.
     *
     *
     * @return PaylianceAdapter appropriate adapter for this Gateway.
     *
     * @throws Exception if this gateway isn't active.
     */
    public function adapter(): PaylianceAdapter
    {
        if ($this->status == GatewayStatus::Sandbox) {
            return new PaylianceStagingAdapter($this, config('services.payliance.staging_url'));
        } elseif ($this->status == GatewayStatus::Active) {
            return new PaylianceProductionAdapter($this, config('services.payliance.production_url'));
        }
        throw new Exception('No adapter available for inactive gateway');
    }
}
