<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Enums\SettingScope;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre l'identité de l'entreprise. Un champ facultatif laissé vide revient à sa valeur
 * par défaut.
 */
final readonly class UpdateOrganizationProfile
{
    private const array OPTIONAL = ['organization.contact_email', 'organization.contact_phone'];

    public function __construct(
        private UpdateSetting $update,
        private ResetSetting $reset,
    ) {}

    /**
     * @param  array<string, string>  $values  clé de réglage => valeur
     */
    public function handle(array $values, ?int $changedBy = null): void
    {
        DB::transaction(function () use ($values, $changedBy): void {
            foreach ($values as $key => $value) {
                if (in_array($key, self::OPTIONAL, true) && trim($value) === '') {
                    $this->reset->handle($key, SettingScope::Organization, null, $changedBy);

                    continue;
                }

                $this->update->handle($key, $value, SettingScope::Organization, null, $changedBy);
            }
        });
    }
}
