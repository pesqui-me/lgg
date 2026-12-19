<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Remplace (ou retire, avec null) le logo de l'entreprise, ou sa version claire pour les fonds
 * sombres ($dark). Formats image matriciels seulement : pas de SVG, qui peut contenir du script.
 */
final readonly class UpdateLogo
{
    public function __construct(
        private Settings $settings,
        private UpdateSetting $update,
        private ResetSetting $reset,
    ) {}

    public function handle(?UploadedFile $file, ?int $changedBy = null, bool $dark = false): ?string
    {
        $key = $dark ? 'organization.logo_dark_path' : 'organization.logo_path';
        $old = (string) $this->settings->get($key);

        if ($file === null) {
            $this->reset->handle($key, SettingScope::Organization, null, $changedBy);
            $path = null;
        } else {
            $stored = $file->store('branding', 'public');
            if ($stored === false) {
                return null;
            }
            $path = $stored;
            $this->update->handle($key, $path, SettingScope::Organization, null, $changedBy);
        }

        if ($old !== '' && $old !== $path) {
            Storage::disk('public')->delete($old);
        }

        return $path;
    }
}
