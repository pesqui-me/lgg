<?php

declare(strict_types=1);

namespace App\Modules\Payments\Livewire;

use App\Modules\Payments\Actions\ChooseProvider;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Exceptions\GatewayError;
use App\Modules\Payments\Exceptions\PaymentRefused;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Queries\ProviderDirectory;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Page de paiement du client : choix du fournisseur quand plusieurs sont actifs, sinon
 * passage direct au paiement ; puis résultat.
 */
#[Layout('layouts::guest')]
final class Checkout extends Component
{
    #[Locked]
    public string $publicId = '';

    public string $error = '';

    public function mount(Payment $payment, ProviderDirectory $providers, ChooseProvider $choose): void
    {
        $this->publicId = $payment->public_id;

        $usable = $providers->usable($payment->currency);
        // Un seul fournisseur : on continue tout de suite, sauf au retour d'un essai.
        if ($payment->isOpen() && count($usable) === 1 && ! request()->boolean('retour')) {
            $this->continueWith($usable[0], $choose);
        }
    }

    public function choose(string $provider, ChooseProvider $choose): void
    {
        $target = Provider::tryFrom($provider);
        if ($target !== null) {
            $this->continueWith($target, $choose);
        }
    }

    public function render(ProviderDirectory $providers): View
    {
        $payment = $this->payment();
        $usable = $providers->usable($payment->currency);

        return view('payments::livewire.checkout', [
            'payment' => $payment,
            'paid' => $payment->status === PaymentStatus::Succeeded,
            'open' => $payment->isOpen(),
            'providers' => $usable,
            'needsKkiapay' => in_array(Provider::KkiaPay, $usable, true),
            'returned' => request()->boolean('retour'),
            'locale' => app()->getLocale(),
        ])->title(Translate::text('payments::payments.checkout.title'));
    }

    private function continueWith(Provider $provider, ChooseProvider $choose): void
    {
        $this->error = '';
        try {
            $checkout = $choose->handle($this->payment(), $provider);
        } catch (PaymentRefused $e) {
            $this->error = $e->getMessage();

            return;
        } catch (GatewayError $e) {
            report($e);
            $this->error = Translate::text('payments::payments.errors.gateway', ['provider' => $provider->label()]);

            return;
        }

        if ($checkout->redirectUrl !== null) {
            $this->redirect($checkout->redirectUrl);

            return;
        }

        $this->dispatch('payments-widget', provider: $provider->value, params: $checkout->widget);
    }

    private function payment(): Payment
    {
        return Payment::query()->where('public_id', $this->publicId)->firstOrFail();
    }
}
