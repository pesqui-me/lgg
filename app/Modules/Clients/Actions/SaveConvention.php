<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Data\ConventionInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Convention;
use App\Support\I18n\TranslatableText;

/**
 * Crée ou modifie une convention. Le nom est enregistré dans la langue de l'écran ; les autres
 * langues déjà saisies sont gardées. Deux conventions en cours ne peuvent pas porter le même nom.
 */
final readonly class SaveConvention
{
    public function handle(ConventionInput $input, ?Convention $convention = null, ?int $by = null): Convention
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $input->name));
        $badge = trim((string) preg_replace('/\s+/u', ' ', $input->badge));
        $color = mb_strtolower(trim($input->color));
        if ($name === '' || mb_strlen($name) > 80) {
            throw ClientRefused::because('convention_name_required');
        }
        if ($badge === '' || mb_strlen($badge) > 12) {
            throw ClientRefused::because('convention_badge_required');
        }
        if (preg_match('/^#[0-9a-f]{6}$/', $color) !== 1) {
            throw ClientRefused::because('convention_color_invalid');
        }
        $taken = Convention::query()->active()
            ->when($convention?->id, fn ($q, int $id) => $q->whereKeyNot($id))
            ->get()
            ->contains(fn (Convention $other): bool => mb_strtolower($other->name->in()) === mb_strtolower($name));
        if ($taken) {
            throw ClientRefused::because('convention_exists');
        }

        $convention ??= new Convention(['created_by' => $by]);
        $convention->fill([
            'name' => TranslatableText::of([...($convention->exists ? $convention->name->values : []), app()->getLocale() => $name]),
            'badge' => $badge,
            'color' => $color,
            'asks_reference' => $input->asksReference,
        ])->save();

        return $convention;
    }
}
