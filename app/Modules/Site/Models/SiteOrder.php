<?php

declare(strict_types=1);

namespace App\Modules\Site\Models;

use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Commande passée sur le site : une offre, une succursale, un client.
 *
 * @property int $id
 * @property string $public_id
 * @property string $code
 * @property int $branch_id
 * @property string $offer_public_id
 * @property string $offer_code
 * @property string $offer_name
 * @property int $amount_minor
 * @property string $currency
 * @property Money $amount
 * @property string $customer_name
 * @property string $customer_email
 * @property string $customer_phone
 * @property string $locale
 * @property string|null $payment_public_id
 * @property int|null $person_id
 * @property int|null $entitlement_id
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $handled_at
 * @property int|null $handled_by
 * @property CarbonImmutable $created_at
 */
final class SiteOrder extends Model
{
    use BelongsToBranch;
    use HasUlids;

    protected $table = 'site_orders';

    protected $fillable = [
        'code', 'branch_id', 'offer_public_id', 'offer_code', 'offer_name', 'amount', 'customer_name',
        'customer_email', 'customer_phone', 'locale', 'payment_public_id', 'paid_at', 'handled_at', 'handled_by',
        'person_id', 'entitlement_id',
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

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'amount_minor' => 'integer',
            'amount' => MoneyCast::class.':amount_minor,currency',
            'paid_at' => 'immutable_datetime',
            'handled_at' => 'immutable_datetime',
            'handled_by' => 'integer',
            'person_id' => 'integer',
            'entitlement_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
