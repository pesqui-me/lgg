<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Organization\Actions\ResetSetting;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Site\Exceptions\SiteRefused;
use App\Modules\Site\Queries\SiteButtons;
use App\Modules\Site\Support\WhatsappNumber;
use Illuminate\Support\Facades\DB;

/**
 * Studio › Boutons : ce que propose le bouton principal du site et le WhatsApp de chaque club.
 * Un numéro vide retire le bouton WhatsApp du club.
 */
final readonly class UpdateSiteButtons
{
    public function __construct(private UpdateSetting $update, private ResetSetting $reset) {}

    /**
     * @param  array<int, string>  $whatsapp  succursale => numéro tel que saisi
     */
    public function handle(string $mainAction, array $whatsapp = [], ?int $by = null): void
    {
        if (! in_array($mainAction, SiteButtons::ACTIONS, true)) {
            throw SiteRefused::because('main_action');
        }

        $numbers = [];
        foreach ($whatsapp as $branchId => $typed) {
            if (trim($typed) === '') {
                $numbers[$branchId] = null;

                continue;
            }
            // Gardé tel que saisi (« +229 01 96 12 34 56 » se lit mieux sur le site) ; le lien le nettoie.
            WhatsappNumber::normalize($typed) ?? throw SiteRefused::because('whatsapp', ['number' => $typed]);
            $numbers[$branchId] = (string) preg_replace('/\s+/', ' ', trim($typed));
        }

        DB::transaction(function () use ($mainAction, $numbers, $by): void {
            $this->update->handle(SiteButtons::MAIN_ACTION, $mainAction, SettingScope::Organization, null, $by);
            foreach ($numbers as $branchId => $number) {
                if ($number === null) {
                    $this->reset->handle(SiteButtons::WHATSAPP, SettingScope::Branch, $branchId, $by);
                } else {
                    $this->update->handle(SiteButtons::WHATSAPP, $number, SettingScope::Branch, $branchId, $by);
                }
            }
        });
    }
}
