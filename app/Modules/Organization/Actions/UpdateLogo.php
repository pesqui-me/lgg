<?php

declare(strict_types=1);

namespace App\Modules\Organization\Actions;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Remplace (ou retire, avec null) le logo de l'entreprise. Formats image matriciels seulement :
 * pas de SVG, qui peut contenir du script.
 */
final readonly class UpdateLogo
{
    public function __construct(
        private Settings $settings,
        private UpdateSetting $update,
        private ResetSetting $reset,
    ) {}

    public function handle(?UploadedFile $file, ?int $changedBy = null): ?string
    {
        $old = (string) $this->settings->get('organization.logo_path');

        if ($file === null) {
            $this->reset->handle('organization.logo_path', SettingScope::Organization, null, $changedBy);
            $path = null;
        } else {
            $stored = $file->store('branding', 'public');
            if ($stored === false) {
                return null;
            }
            $path = $stored;
            $this->update->handle('organization.logo_path', $path, SettingScope::Organization, null, $changedBy);
        }

        if ($old !== '' && $old !== $path) {
            Storage::disk('public')->delete($old);
        }

        return $path;
    }
}
