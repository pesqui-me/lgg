<?php

declare(strict_types=1);

namespace App\Modules\Payments\Livewire;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Payments\Actions\StartPayment;
use App\Modules\Payments\Actions\UpdatePaymentProviders;
use App\Modules\Payments\Data\NewPayment;
use App\Modules\Payments\Data\ProviderState;
use App\Modules\Payments\Exceptions\PaymentRefused;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Queries\ProviderDirectory;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Paiement en ligne : activer chaque fournisseur, voir si ses clés sont en place, tester,
 * et suivre les derniers paiements.
 */
#[Layout('layouts::admin')]
final class ProviderSettings extends Component
{
    /** Montant du paiement d'essai, en unités de la devise (le minimum de KkiaPay est 100 F CFA). */
    private const string TEST_AMOUNT = '100';

    /** @var array<string, bool> */
    public array $enabled = [];

    public string $error = '';

    public function mount(ProviderDirectory $providers): void
    {
        $this->authorizeAccess();
        foreach ($providers->states() as $state) {
            $this->enabled[$state->provider->value] = $state->enabled;
        }
    }

    public function save(UpdatePaymentProviders $update): void
    {
        $this->authorizeAccess();
        $update->handle(array_map(fn (mixed $v): bool => (bool) $v, $this->enabled), $this->actorId());
        session()->flash('payments.saved', true);
    }

    public function test(StartPayment $start, Settings $settings, BranchContext $context, Branches $branches): void
    {
        $this->authorizeAccess();
        $this->error = '';
        $branchId = $context->id() ?? ($branches->activeIds()[0] ?? null);
        if ($branchId === null) {
            return;
        }

        try {
            $payment = $start->handle(new NewPayment(
                $branchId,
                Money::fromDecimal(self::TEST_AMOUNT, (string) $settings->get('organization.currency', $branchId)),
                Translate::text('payments::payments.settings.test_description'),
                'test',
                returnUrl: route('payments.settings'),
                customer: ['name' => (string) auth()->user()?->getAttribute('name'), 'email' => (string) auth()->user()?->getAttribute('email')],
            ));
        } catch (PaymentRefused $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->redirect(route('payments.checkout', $payment));
    }

    public function render(ProviderDirectory $providers, Settings $settings, BranchContext $context): View
    {
        $currency = (string) $settings->get('organization.currency', $context->id());

        return view('payments::livewire.settings', [
            'states' => $providers->states(),
            'licensed' => $providers->licensed(),
            'usable' => $providers->usable($currency),
            'currency' => $currency,
            'supports' => array_map(fn (ProviderState $s): bool => in_array($currency, $providers->gateway($s->provider)->currencies(), true), $providers->states()),
            'payments' => Payment::query()->latest('id')->limit(20)->get(),
            'locale' => app()->getLocale(),
            'timezone' => (string) $settings->get('organization.timezone', $context->id()),
        ])->title(Translate::text('payments::payments.settings.title'));
    }

    private function authorizeAccess(): void
    {
        abort_unless(Gate::allows('payments.manage_providers'), 403);
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
