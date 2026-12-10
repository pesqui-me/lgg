<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Modules\Payments\Events\PaymentSucceeded;
use App\Modules\Site\Http\SetSiteLocale;
use App\Modules\Site\Listeners\MarkOrderPaidOnPayment;
use App\Modules\Site\Livewire\ImageStudio;
use App\Modules\Site\Livewire\OrderList;
use App\Modules\Site\Livewire\Purchase;
use App\Modules\Site\Livewire\Studio;
use App\Modules\Site\Queries\SiteImages;
use App\Modules\Site\Queries\SiteTexts;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class SiteServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SiteTexts::class);
        $this->app->scoped(SiteImages::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadTranslationsFrom(__DIR__.'/Resources/lang', 'site');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'site');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');

        Livewire::addComponent(name: 'site.purchase', class: Purchase::class);
        Livewire::addComponent(name: 'site.studio', class: Studio::class);
        Livewire::addComponent(name: 'site.orders', class: OrderList::class);
        Livewire::addComponent(name: 'site.images', class: ImageStudio::class);
        // La langue choisie sur le site suit le client dans les requêtes Livewire.
        Livewire::addPersistentMiddleware([SetSiteLocale::class]);

        Event::listen(PaymentSucceeded::class, MarkOrderPaidOnPayment::class);
    }
}
