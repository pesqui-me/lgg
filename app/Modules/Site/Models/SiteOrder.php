<?php

declare(strict_types=1);

namespace App\Modules\Site\Models;

use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Clients\Data\ClientInput;
use App\Support\Branches\BelongsToBranch;
use App\Support\I18n\Translate;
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
 * @property int|null $list_price_minor
 * @property string|null $price_rule
 * @property string|null $price_label
 * @property int|null $registration_fee_minor
 * @property int|null $registration_fee_list_minor
 * @property string|null $registration_fee_label
 * @property string $customer_name
 * @property string $customer_email
 * @property string $customer_phone
 * @property string $locale
 * @property bool $renewal
 * @property string|null $payment_public_id
 * @property int|null $person_id
 * @property int|null $entitlement_id
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $reserved_at
 * @property CarbonImmutable|null $reservation_alerted_at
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
        'person_id', 'entitlement_id', 'list_price_minor', 'price_rule', 'price_label',
        'registration_fee_minor', 'registration_fee_list_minor', 'registration_fee_label', 'renewal', 'starts_on',
        'reserved_at', 'reservation_alerted_at',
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
     * La fiche client à créer à partir de la commande. Le nom saisi sur le site est en un seul
     * champ : premier mot = prénom, le reste = nom.
     */
    public function clientInput(): ClientInput
    {
        $parts = preg_split('/\s+/u', trim($this->customer_name)) ?: [];
        $first = (string) array_shift($parts);
        $last = $parts !== [] ? implode(' ', $parts) : $first;

        return new ClientInput($first, $last, $this->customer_phone, $this->customer_email, homeBranchId: $this->branch_id);
    }

    /** Réservée en ligne, à payer à l'accueil, et pas encore reçue. */
    public function isReservation(): bool
    {
        return $this->reserved_at !== null && $this->paid_at === null;
    }

    /** Jusqu'à quand la réservation tient (le délai se calcule, il n'est pas stocké). */
    public function reservedUntil(int $hours): ?CarbonImmutable
    {
        return $this->reserved_at?->addHours($hours);
    }

    /** La promotion qui a donné le prix payé, ou null. */
    public function promotionPublicId(): ?string
    {
        return $this->price_rule !== null && str_starts_with($this->price_rule, 'promo:') ? substr($this->price_rule, 6) : null;
    }

    /** Le prix public du jour s'il était plus haut que le prix payé, sinon null. */
    public function listPrice(): ?Money
    {
        return $this->list_price_minor !== null && $this->list_price_minor > $this->amount_minor
            ? Money::of($this->list_price_minor, $this->currency)
            : null;
    }

    /** Les frais d'inscription payés avec la commande (zéro s'ils étaient offerts), ou null s'il n'y en a pas. */
    public function registrationFee(): ?Money
    {
        return $this->registration_fee_minor !== null ? Money::of($this->registration_fee_minor, $this->currency) : null;
    }

    /** Le montant des frais d'inscription s'ils ont été offerts, sinon null. */
    public function registrationFeeOffered(): ?Money
    {
        return $this->registration_fee_list_minor !== null && $this->registration_fee_list_minor > (int) $this->registration_fee_minor
            ? Money::of($this->registration_fee_list_minor, $this->currency)
            : null;
    }

    /** Ce que le client a payé : l'offre et, pour un nouveau client, ses frais d'inscription. */
    public function total(): Money
    {
        $fee = $this->registrationFee();

        return $fee !== null ? $this->amount->plus($fee) : $this->amount;
    }

    /**
     * Ce que le client fait ensuite : présenter son code à l'accueil, ou rien pour un renouvellement
     * ouvert « à la suite » (avec son premier jour).
     */
    public function nextStep(string $club, string $locale, ?string $timezone = null): string
    {
        if ($this->starts_on === null || ! $this->renewal) {
            return Translate::text('site::site.order.next', ['club' => $club], $locale);
        }
        $today = CarbonImmutable::now($timezone ?? (string) config('app.timezone'))->toDateString();
        $offer = $this->offer_name;

        return $this->starts_on->toDateString() <= $today
            ? Translate::text('site::site.order.next_renewal_today', ['offer' => $offer], $locale)
            : Translate::text('site::site.order.next_renewal', ['offer' => $offer, 'date' => OfferTerms::longDay($this->starts_on->toDateString(), $locale)], $locale);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'amount_minor' => 'integer',
            'list_price_minor' => 'integer',
            'registration_fee_minor' => 'integer',
            'registration_fee_list_minor' => 'integer',
            'amount' => MoneyCast::class.':amount_minor,currency',
            'paid_at' => 'immutable_datetime',
            'handled_at' => 'immutable_datetime',
            'reserved_at' => 'immutable_datetime',
            'reservation_alerted_at' => 'immutable_datetime',
            'handled_by' => 'integer',
            'person_id' => 'integer',
            'entitlement_id' => 'integer',
            'renewal' => 'boolean',
            'starts_on' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
