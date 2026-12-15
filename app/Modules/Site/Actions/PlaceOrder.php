<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Payments\Contracts\Payments;
use App\Modules\Payments\Data\NewPayment;
use App\Modules\Payments\Exceptions\PaymentRefused;
use App\Modules\Site\Data\OrderRequest;
use App\Modules\Site\Exceptions\OrderRefused;
use App\Modules\Site\Models\SiteOrder;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre la commande au prix du jour et ouvre le paiement en ligne. Renvoie la commande et
 * l'adresse de la page de paiement.
 */
final readonly class PlaceOrder
{
    private const string CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private Branches $branches,
        private Offers $offers,
        private Payments $payments,
    ) {}

    /**
     * @return array{0: SiteOrder, 1: string}
     *
     * @throws OrderRefused
     */
    public function handle(OrderRequest $request): array
    {
        $branch = $this->branches->findByCode($request->branchCode);
        $offer = $branch === null ? null : $this->offers->findPublic($request->offerPublicId, $branch->id, $request->locale);
        if ($branch === null || $offer === null) {
            throw OrderRefused::because('offer_unavailable');
        }

        return DB::transaction(function () use ($request, $branch, $offer): array {
            $order = SiteOrder::query()->create([
                'code' => $this->uniqueCode(),
                'branch_id' => $branch->id,
                'offer_public_id' => $offer->publicId,
                'offer_code' => $offer->code,
                'offer_name' => mb_substr($offer->name, 0, 190),
                'amount' => $offer->price,
                'customer_name' => trim($request->name),
                'customer_email' => mb_strtolower(trim($request->email)),
                'customer_phone' => trim($request->phone),
                'locale' => $request->locale,
            ]);

            try {
                $payment = $this->payments->start(new NewPayment(
                    $branch->id,
                    $offer->price,
                    $offer->name.' — '.$branch->name,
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

    private function uniqueCode(): string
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
