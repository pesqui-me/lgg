<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Data\NewPayment;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Exceptions\PaymentRefused;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Queries\ProviderDirectory;
use Carbon\CarbonImmutable;

/**
 * Ouvre une demande de paiement. Le client choisit ensuite son fournisseur sur la page de
 * paiement (directement s'il n'y en a qu'un).
 */
final readonly class StartPayment
{
    public function __construct(private ProviderDirectory $providers) {}

    /**
     * @throws PaymentRefused
     */
    public function handle(NewPayment $request): Payment
    {
        if (! $request->amount->isPositive()) {
            throw PaymentRefused::because('amount');
        }
        if ($this->providers->usable($request->amount->currency->code) === []) {
            throw PaymentRefused::because('no_provider');
        }

        return Payment::query()->create([
            'branch_id' => $request->branchId,
            'amount' => $request->amount,
            'status' => PaymentStatus::Pending,
            'description' => mb_substr(trim($request->description), 0, 190),
            'purpose' => $request->purpose,
            'purpose_reference' => $request->purposeReference,
            'return_url' => $request->returnUrl,
            'customer' => array_filter($request->customer, fn (string $v): bool => trim($v) !== ''),
            'metadata' => $request->metadata,
            'expires_at' => CarbonImmutable::now()->addMinutes((int) config('payments.expires_after_minutes', 60)),
        ]);
    }
}
