<?php

declare(strict_types=1);

namespace App\Modules\Organization;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\Events\BranchCreated;
use App\Modules\Organization\Queries\BranchDirectory;
use App\Modules\Organization\Queries\CascadingSettings;
use App\Support\Notifications\Channel;
use App\Support\Notifications\EventDefinition;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use Illuminate\Support\ServiceProvider;

final class OrganizationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SettingsRegistry::class);
        $this->app->bind(Settings::class, CascadingSettings::class);
        $this->app->bind(Branches::class, BranchDirectory::class);
    }

    public function boot(SettingsRegistry $registry, NotificationCatalog $catalog): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'organization');

        $registry->declare(
            new SettingDefinition('organization.name', SettingType::String, (string) config('app.name', 'NOGYM')),
            new SettingDefinition('organization.currency', SettingType::Currency, 'XOF'),
            new SettingDefinition('organization.timezone', SettingType::Timezone, 'Africa/Porto-Novo'),
            new SettingDefinition('organization.locale', SettingType::Locale, (string) config('app.locale', 'fr'), SettingScope::Person),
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
