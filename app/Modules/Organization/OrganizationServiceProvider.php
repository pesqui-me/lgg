<?php

declare(strict_types=1);

namespace App\Modules\Organization;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Branding;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\Events\BranchCreated;
use App\Modules\Organization\Livewire\OrganizationProfile;
use App\Modules\Organization\Queries\BranchDirectory;
use App\Modules\Organization\Queries\BrandFromSettings;
use App\Modules\Organization\Queries\CascadingSettings;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Navigation\NavSection;
use App\Support\Notifications\Channel;
use App\Support\Notifications\EventDefinition;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Symfony\Component\Mime\Address;

final class OrganizationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsRegistry::class);
        $this->app->bind(Settings::class, CascadingSettings::class);
        $this->app->bind(Branches::class, BranchDirectory::class);
        $this->app->scoped(Branding::class, BrandFromSettings::class);
    }

    public function boot(SettingsRegistry $registry, NotificationCatalog $catalog, Navigation $navigation): void
    {
        $navigation->add(new NavItem('organization', 'organization::organization.profile.nav', 'organization.profile', 'building', ['organization.manage_settings'], NavSection::Settings, 10, description: 'organization::organization.profile.nav_description'));

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'organization');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'organization');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'organization.profile', class: OrganizationProfile::class);

        // Le nom, le logo et la couleur de l'entreprise dans toutes les mises en page.
        View::composer('*', function (\Illuminate\View\View $view): void {
            $view->with('brand', $this->app->make(Branding::class)->current());
        });

        // Les e-mails partent au nom de l'entreprise, quelle que soit la boîte d'envoi.
        Event::listen(MessageSending::class, function (MessageSending $event): void {
            $from = $event->message->getFrom()[0] ?? null;
            if ($from !== null) {
                $event->message->from(new Address($from->getAddress(), $this->app->make(Branding::class)->current()->name));
            }
        });

        $registry->declare(
            new SettingDefinition('organization.name', SettingType::String, (string) config('app.name', 'NOGYM')),
            new SettingDefinition('organization.currency', SettingType::Currency, 'XOF'),
            new SettingDefinition('organization.timezone', SettingType::Timezone, 'Africa/Porto-Novo'),
            new SettingDefinition('organization.locale', SettingType::Locale, (string) config('app.locale', 'fr'), SettingScope::Person),
            // Identité de l'entreprise : tout se règle dans l'application, rien n'est écrit dans le code.
            new SettingDefinition('organization.brand_color', SettingType::Color, '#f39000'),
            new SettingDefinition('organization.logo_path', SettingType::String, ''),
            // Le même logo, en clair, pour les fonds sombres (site public, borne).
            new SettingDefinition('organization.logo_dark_path', SettingType::String, ''),
            new SettingDefinition('organization.contact_email', SettingType::Email, ''),
            new SettingDefinition('organization.contact_phone', SettingType::String, ''),
        );

        $catalog->declare(
            new EventDefinition('organization.branch_created', BranchCreated::class, 'organization', ['code'], defaultRules: [
                new Rule(
                    'organization.branch_created.direction',
                    'organization.branch_created',
                    [Recipient::role('owner'), Recipient::role('director')],
                    [Channel::InApp],
                    allBranches: true,
                ),
            ]),
        );
    }
}
