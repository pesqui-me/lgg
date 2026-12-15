<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Payments\Contracts\Payments;
use App\Modules\Payments\Data\NewPayment;
use App\Modules\Payments\Exceptions\PaymentRefused;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Offers\OnlineRenewals;
use App\Support\Offers\RenewalRequest;
use Illuminate\Support\Facades\DB;

/**
 * Le client renouvelle son abonnement depuis le lien de sa carte : la commande est celle de sa
 * fiche (pas de frais d'inscription, pas de promotion « nouveaux clients »), au prix en ligne de ce
 * client, et s'active seule une fois payée (MarkOrderPaid). Renvoie la commande et l'adresse de la
 * page de paiement ; rien à payer (promotion à 100 %) : la commande est payée tout de suite.
 */
final readonly class PlaceRenewal
{
    public function __construct(
        private Branches $branches,
        private Offers $offers,
        private Payments $payments,
        private Clients $clients,
        private Settings $settings,
        private PlaceOrder $orders,
        private MarkOrderPaid $markPaid,
    ) {}

    /**
     * @return array{0: SiteOrder, 1: string}
     *
     * @throws OrderRefused
     */
    public function handle(RenewalRequest $request): array
    {
        $client = $this->clients->findById($request->personId);
        if ($client === null || $client->id !== $request->personId) {
            throw OrderRefused::because('unknown_client');
        }
        $quote = $this->quote($request);
        $branch = collect($this->branches->directory())->firstWhere('id', $request->branchId);
        if ($quote === null || $branch === null) {
            throw OrderRefused::because('offer_unavailable');
        }
        if ($quote->price->isZero()) {
            $order = $this->create($request, $client, $quote);
            $this->markPaid->handle($order->public_id, null);

            return [$order->refresh(), $this->returnUrl($request, $order)];
        }
        if (! $this->payments->isAvailable((string) $this->settings->get('organization.currency', $request->branchId))) {
            throw OrderRefused::because('payment_unavailable');
        }

        return DB::transaction(function () use ($request, $client, $quote, $branch): array {
            $order = $this->create($request, $client, $quote);

            try {
                $payment = $this->payments->start(new NewPayment(
                    $request->branchId,
                    $quote->price,
                    $quote->offer->name.' — '.$branch->name,
                    'site_order',
                    $order->public_id,
                    $this->returnUrl($request, $order),
                    array_filter(['name' => $order->customer_name, 'email' => $order->customer_email, 'phone' => $order->customer_phone]),
                ));
            } catch (PaymentRefused) {
                throw OrderRefused::because('payment_unavailable');
            }

            $order->payment_public_id = $payment->publicId;
            $order->save();

            return [$order, $payment->checkoutUrl];
        });
    }

    /** La page de retour, avec la commande : le téléphone y montre où en est le paiement. */
    private function returnUrl(RenewalRequest $request, SiteOrder $order): string
    {
        return $request->returnUrl.(str_contains($request->returnUrl, '?') ? '&' : '?').OnlineRenewals::RETURN_PARAM.'='.$order->public_id;
    }

    /** La durée choisie, parmi celles que ce client peut reprendre en ligne. */
    private function quote(RenewalRequest $request): ?PriceQuote
    {
        foreach ($this->offers->renewals($request->currentCode, $request->branchId, $request->personId, $request->locale) as $quote) {
            if ($quote->offer->publicId === $request->durationPublicId) {
                return $quote;
            }
        }

        return null;
    }

    private function create(RenewalRequest $request, ClientCard $client, PriceQuote $quote): SiteOrder
    {
        $offer = $quote->offer;

        return SiteOrder::query()->create([
            'code' => $this->orders->uniqueCode(),
            'branch_id' => $request->branchId,
            'offer_public_id' => $offer->publicId,
            'offer_code' => $offer->code,
            'offer_name' => mb_substr($offer->name, 0, 190),
            'amount' => $quote->price,
            'list_price_minor' => $offer->price->amountMinor,
            'price_rule' => $quote->rule,
            'price_label' => $quote->isReduced() ? mb_substr($quote->label, 0, 190) : null,
            'customer_name' => mb_substr($client->name, 0, 120),
            'customer_email' => mb_strtolower(trim((string) $client->email)),
            'customer_phone' => trim((string) $client->phone),
            'locale' => $request->locale,
            'person_id' => $client->id,
            'renewal' => true,
        ]);
    }
}
