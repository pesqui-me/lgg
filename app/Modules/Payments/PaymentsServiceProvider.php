<?php

declare(strict_types=1);

namespace App\Modules\Payments;

use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\SettingsRegistry;
use App\Modules\Payments\Contracts\Payments;
use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Events\PaymentSucceeded;
use App\Modules\Payments\Livewire\Checkout;
use App\Modules\Payments\Livewire\ProviderSettings;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Navigation\NavSection;
use App\Support\Notifications\Channel;
use App\Support\Notifications\EventDefinition;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Payments::class, PaymentDesk::class);
    }

    public function boot(SettingsRegistry $registry, NotificationCatalog $catalog, Navigation $navigation): void
    {
        $navigation->add(new NavItem('payments', 'payments::payments.settings.nav', 'payments.settings', 'credit-card', ['payments.manage_providers'], NavSection::Settings, 30, description: 'payments::payments.settings.nav_description'));

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'payments');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'payments');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'payments.checkout', class: Checkout::class);
        Livewire::addComponent(name: 'payments.settings', class: ProviderSettings::class);

        // Chaque fournisseur s'active dans l'application ; ses clés restent sur le serveur.
        foreach (Provider::cases() as $provider) {
            $registry->declare(new SettingDefinition($provider->enabledSetting(), SettingType::Boolean, false));
        }

        $catalog->declare(
            new EventDefinition('payments.payment_succeeded', PaymentSucceeded::class, 'payments', ['amount', 'description', 'customer', 'provider'], ['amount_minor'], [
                new Rule(
                    'payments.payment_succeeded.team',
                    'payments.payment_succeeded',
                    [Recipient::role('owner'), Recipient::role('director'), Recipient::role('manager')],
                    [Channel::InApp],
                ),
            ]),
        );
    }
}
