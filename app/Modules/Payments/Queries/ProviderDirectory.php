<?php

declare(strict_types=1);

namespace App\Modules\Payments\Queries;

use App\Modules\Licensing\Enums\Module;
use App\Modules\Licensing\Licence;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Payments\Data\ProviderState;
use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Gateways\FedaPayGateway;
use App\Modules\Payments\Gateways\Gateway;
use App\Modules\Payments\Gateways\KkiaPayGateway;
use Illuminate\Contracts\Container\Container;

/**
 * Les fournisseurs de l'installation : activés dans l'application, clés présentes sur le
 * serveur, et paiement en ligne compris dans la licence.
 */
final readonly class ProviderDirectory
{
    public function __construct(
        private Container $container,
        private Settings $settings,
        private Licence $licence,
    ) {}

    public function gateway(Provider $provider): Gateway
    {
        return $this->container->make(match ($provider) {
            Provider::FedaPay => FedaPayGateway::class,
            Provider::KkiaPay => KkiaPayGateway::class,
        });
    }

    public function licensed(): bool
    {
        return $this->licence->allows(Module::OnlinePayments);
    }

    /**
     * @return list<ProviderState>
     */
    public function states(): array
    {
        return array_map(function (Provider $provider): ProviderState {
            $gateway = $this->gateway($provider);

            return new ProviderState(
                $provider,
                (bool) $this->settings->get($provider->enabledSetting()),
                $gateway->isConfigured(),
                $gateway->isSandbox(),
                route('payments.webhook', $provider->value),
            );
        }, Provider::cases());
    }

    /**
     * Fournisseurs proposés au client pour cette devise, dans l'ordre d'affichage.
     *
     * @return list<Provider>
     */
    public function usable(string $currency): array
    {
        if (! $this->licensed()) {
            return [];
        }

        $usable = [];
        foreach ($this->states() as $state) {
            if ($state->isUsable() && in_array($currency, $this->gateway($state->provider)->currencies(), true)) {
                $usable[] = $state->provider;
            }
        }

        return $usable;
    }
}
