<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Data\RegistrationFee;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Payments\Contracts\Payments;
use App\Modules\Payments\Data\NewPayment;
use App\Modules\Payments\Exceptions\PaymentRefused;
use App\Modules\Site\Data\OrderRequest;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Offers\HolderStanding;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre la commande au prix en ligne du jour (promotion comprise) et ouvre le paiement en
 * ligne. Renvoie la commande et l'adresse de la page de paiement. Une découverte offerte n'a rien
 * à payer : la commande est réservée tout de suite et l'adresse est celle de la commande.
 * Avec $reserve, rien ne se paie en ligne : le client réserve et paie à l'accueil (paiement en
 * ligne coupé, ou choix du client). L'accueil est prévenu, le client reçoit le récapitulatif.
 */
final readonly class PlaceOrder
{
    private const string CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private Branches $branches,
        private Offers $offers,
        private Payments $payments,
        private Clients $clients,
        private MarkOrderPaid $markPaid,
        private ReserveOrder $reserve,
    ) {}

    /**
     * @return array{0: SiteOrder, 1: string}
     *
     * @throws OrderRefused
     */
    public function handle(OrderRequest $request, bool $reserve = false): array
    {
        $branch = $this->branches->findByCode($request->branchCode);
        // Le prix en ligne du jour : prix public ou promotion en cours (le code promo en ouvre une).
        $quote = $branch === null ? null : $this->offers->publicQuote($request->offerPublicId, $branch->id, $request->locale, $request->promoCode, $request->returning);
        if ($branch === null || $quote === null) {
            throw OrderRefused::because('offer_unavailable');
        }
        $standings = $this->standings($request);
        $this->checkNewcomer($quote, $standings);
        // Un nouveau client (aucun abonnement ni carnet sous ce téléphone ou cet e-mail) paie les
        // frais d'inscription de la succursale avec son abonnement ou son carnet.
        $fee = app()->bound(OfferHolders::class) && $this->isNew($standings) ? $this->offers->registrationFee($branch->id, [$quote], $request->locale) : null;
        $total = $fee !== null ? $quote->price->plus($fee->due()) : $quote->price;

        if ($total->isZero()) {
            $order = $this->create($request, $branch->id, $quote, $fee);
            $this->markPaid->handle($order->public_id, null);

            return [$order->refresh(), route('site.order', $order)];
        }

        if ($reserve) {
            $order = $this->reserve->handle($this->create($request, $branch->id, $quote, $fee), $branch->name);

            return [$order, route('site.order', $order)];
        }

        return DB::transaction(function () use ($request, $branch, $quote, $fee, $total): array {
            $order = $this->create($request, $branch->id, $quote, $fee);

            try {
                $payment = $this->payments->start(new NewPayment(
                    $branch->id,
                    $total,
                    $quote->offer->name.' — '.$branch->name,
                    'site_order',
                    $order->public_id,
                    route('site.order', $order),
                    ['name' => $order->customer_name, 'email' => $order->customer_email, 'phone' => $order->customer_phone],
                ));
            } catch (PaymentRefused) {
                throw OrderRefused::because('payment_unavailable');
            }

            $order->payment_public_id = $payment->publicId;
            $order->save();

            return [$order, $payment->checkoutUrl];
        });
    }

    private function create(OrderRequest $request, int $branchId, PriceQuote $quote, ?RegistrationFee $fee): SiteOrder
    {
        $offer = $quote->offer;

        return SiteOrder::query()->create([
            'code' => $this->uniqueCode(),
            'branch_id' => $branchId,
            'offer_public_id' => $offer->publicId,
            'offer_code' => $offer->code,
            'offer_name' => mb_substr($offer->name, 0, 190),
            'amount' => $quote->price,
            'list_price_minor' => $offer->price->amountMinor,
            'price_rule' => $quote->rule,
            'price_label' => $quote->isReduced() ? mb_substr($quote->label, 0, 190) : null,
            'registration_fee_minor' => $fee?->due()->amountMinor,
            'registration_fee_list_minor' => $fee?->amount->amountMinor,
            'registration_fee_label' => $fee !== null && $fee->isOffered() ? mb_substr($fee->offeredLabel, 0, 190) : null,
            'customer_name' => trim($request->name),
            'customer_email' => mb_strtolower(trim($request->email)),
            'customer_phone' => trim($request->phone),
            'locale' => $request->locale,
        ]);
    }

    /**
     * Ce que le club sait des clients qui ont ce téléphone ou cet e-mail.
     *
     * @return list<HolderStanding>
     */
    private function standings(OrderRequest $request): array
    {
        if (! app()->bound(OfferHolders::class)) {
            return [];
        }
        $today = CarbonImmutable::now()->toDateString();
        $out = [];
        foreach ($this->clients->lookalikes(trim($request->phone), mb_strtolower(trim($request->email))) as $client) {
            $out[] = app(OfferHolders::class)->standing($client->id, $today);
        }

        return $out;
    }

    /**
     * Nouveau client : aucune fiche à ce téléphone ou cet e-mail n'a eu d'abonnement ni de carnet.
     *
     * @param  list<HolderStanding>  $standings
     */
    private function isNew(array $standings): bool
    {
        foreach ($standings as $standing) {
            if (! $standing->isNew) {
                return false;
            }
        }

        return true;
    }

    /**
     * Une découverte, ou une promotion réservée aux nouveaux clients, se refuse avant le paiement
     * si ce téléphone ou cet e-mail est déjà celui d'un client du club qui a eu un abonnement, un
     * carnet ou sa découverte. L'accueil vérifie encore à l'activation (autre numéro).
     *
     * @param  list<HolderStanding>  $standings
     *
     * @throws OrderRefused
     */
    private function checkNewcomer(PriceQuote $quote, array $standings): void
    {
        $trial = $quote->offer->kind === OfferKind::Trial;
        if (! $trial && ! $quote->newClientsOnly) {
            return;
        }
        foreach ($standings as $standing) {
            if ($trial && ($standing->trialOn !== null || ! $standing->isNew)) {
                throw OrderRefused::because('trial_not_new');
            }
            if (! $trial && ! $standing->isNew) {
                throw OrderRefused::because('promo_not_new', ['label' => $quote->label]);
            }
        }
    }

    /** Un code de commande court, lisible au téléphone, jamais deux fois le même. */
    public function uniqueCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (SiteOrder::query()->where('code', $code)->exists());

        return $code;
    }
}
