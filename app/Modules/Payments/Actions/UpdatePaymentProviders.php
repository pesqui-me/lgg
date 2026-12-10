<?php

declare(strict_types=1);

namespace App\Modules\Payments\Actions;

use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Payments\Enums\Provider;
use Illuminate\Support\Facades\DB;

/**
 * Active ou désactive chaque fournisseur pour toute l'organisation.
 */
final readonly class UpdatePaymentProviders
{
    public function __construct(private UpdateSetting $update) {}

    /**
     * @param  array<string, bool>  $enabled  valeur du fournisseur => actif
     */
    public function handle(array $enabled, ?int $changedBy = null): void
    {
        DB::transaction(function () use ($enabled, $changedBy): void {
            foreach (Provider::cases() as $provider) {
                if (array_key_exists($provider->value, $enabled)) {
                    $this->update->handle($provider->enabledSetting(), $enabled[$provider->value], SettingScope::Organization, null, $changedBy);
                }
            }
        });
    }
}
