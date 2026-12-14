<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;

/**
 * Ouvre ou ferme la pré-inscription par QR code d'une succursale. Fermée, la page publique
 * répond « introuvable » ; les pré-inscriptions déjà faites restent valables jusqu'à leur fin.
 */
final readonly class SwitchPreRegistration
{
    public const string SETTING = 'clients.pre_registration';

    public function __construct(private UpdateSetting $update) {}

    public function handle(int $branchId, bool $open, ?int $changedBy = null): void
    {
        $this->update->handle(self::SETTING, $open, SettingScope::Branch, $branchId, $changedBy);
    }
}
