<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use App\Modules\Notifications\Channels\ChannelRegistry;
use App\Modules\Notifications\Channels\MailChannel;
use App\Modules\Notifications\Console\EscalateCommand;
use App\Modules\Notifications\Console\SendDigestsCommand;
use App\Modules\Notifications\Listeners\ResolveActionItems;
use App\Modules\Notifications\Listeners\SendNotifications;
use App\Modules\Notifications\Livewire\Bell;
use App\Modules\Notifications\Livewire\HomeDecide;
use App\Modules\Notifications\Livewire\Inbox;
use App\Modules\Notifications\Livewire\Preferences;
use App\Modules\Notifications\Livewire\Rules;
use App\Modules\Notifications\Queries\BranchRuleSwitches;
use App\Modules\Organization\Data\SettingDefinition;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Enums\SettingType;
use App\Modules\Organization\SettingsRegistry;
use App\Support\Commands\CommandAction;
use App\Support\Commands\CommandRegistry;
use App\Support\Home\HomeColumn;
use App\Support\Home\HomeKind;
use App\Support\Home\HomePanel;
use App\Support\Home\HomeRegistry;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Navigation\NavSection;
use App\Support\Notifications\NotifiableEvent;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\ResolvesActionItem;
use App\Support\Notifications\RuleSwitches;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class NotificationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(NotificationCatalog::class);
        // Grilles « Qui est prévenu » des modules : un rôle par règle et par succursale.
        $this->app->bind(RuleSwitches::class, BranchRuleSwitches::class);
        $this->app->singleton(ChannelRegistry::class, function (): ChannelRegistry {
            $registry = new ChannelRegistry;
            $registry->register(new MailChannel);

            return $registry;
        });
    }

    public function boot(SettingsRegistry $settings, Navigation $navigation, HomeRegistry $home, CommandRegistry $commands): void
    {
        $navigation->add(new NavItem('notification-rules', 'notifications::notifications.rules.title', 'notifications.rules', 'bell-ring', ['notifications.manage_rules', 'notifications.manage_branch_rules'], NavSection::Settings, 40, description: 'notifications::notifications.rules.nav_description'));

        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'notifications');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'notifications');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'notifications.bell', class: Bell::class);
        Livewire::addComponent(name: 'notifications.inbox', class: Inbox::class);
        Livewire::addComponent(name: 'notifications.preferences', class: Preferences::class);
        Livewire::addComponent(name: 'notifications.rules', class: Rules::class);
        Livewire::addComponent(name: 'notifications.home-decide', class: HomeDecide::class);
        $home->panel(new HomePanel('notifications.decide', 'notifications.home-decide', [HomeKind::Manager, HomeKind::Owner], HomeColumn::Side, 10));
        $commands->action(new CommandAction('notifications.inbox', 'notifications::notifications.command.inbox', 'notifications.inbox', 'bell', keywords: 'notifications::notifications.command.keywords', order: 70));

        if ($this->app->runningInConsole()) {
            $this->commands([SendDigestsCommand::class, EscalateCommand::class]);
        }

        // Écoute tous les événements notifiables, quel que soit le module qui les émet.
        Event::listen(NotifiableEvent::class, SendNotifications::class);
        Event::listen(ResolvesActionItem::class, ResolveActionItems::class);

        $settings->declare(
            new SettingDefinition('notifications.digest_at', SettingType::Time, '21:00', SettingScope::Branch),
            new SettingDefinition('notifications.quiet_enabled', SettingType::Boolean, false, SettingScope::Person),
            new SettingDefinition('notifications.quiet_start', SettingType::Time, '22:00', SettingScope::Person),
            new SettingDefinition('notifications.quiet_end', SettingType::Time, '06:00', SettingScope::Person),
        );
    }
}
