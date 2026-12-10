<?php

declare(strict_types=1);

namespace App\Modules\Payments\Models;

use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Enums\Provider;
use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une demande de paiement en ligne, du choix du fournisseur à sa confirmation.
 *
 * @property int $id
 * @property string $public_id
 * @property int $branch_id
 * @property Provider|null $provider
 * @property string|null $provider_reference
 * @property int $amount_minor
 * @property string $currency
 * @property Money $amount
 * @property PaymentStatus $status
 * @property string $description
 * @property string $purpose
 * @property string|null $purpose_reference
 * @property string|null $return_url
 * @property array<string, string>|null $customer
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Payment extends Model
{
    use BelongsToBranch;
    use HasUlids;

    protected $table = 'payments';

    protected $fillable = [
        'branch_id', 'provider', 'provider_reference', 'amount', 'status', 'description', 'purpose',
        'purpose_reference', 'return_url', 'customer', 'metadata', 'expires_at', 'completed_at',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** Encore payable : pas encaissé et pas expiré (calculé, jamais stocké). */
    public function isOpen(?CarbonImmutable $now = null): bool
    {
        return $this->status === PaymentStatus::Pending && $this->expires_at->isAfter($now ?? CarbonImmutable::now());
    }

    /**
     * @return HasMany<PaymentEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'provider' => Provider::class,
            'amount_minor' => 'integer',
            'amount' => MoneyCast::class.':amount_minor,currency',
            'status' => PaymentStatus::class,
            'customer' => 'array',
            'metadata' => 'array',
            'expires_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
