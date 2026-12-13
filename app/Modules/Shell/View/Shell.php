<?php

declare(strict_types=1);

namespace App\Modules\Shell\View;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Contracts\StationMode;
use App\Modules\Identity\Data\StationView;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Shell\Data\MenuEntry;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavItem;
use App\Support\Navigation\NavSection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Ce que la coquille de gestion affiche autour de chaque écran : le menu de la personne
 * connectée, ses réglages, qui elle est et où elle travaille.
 */
final readonly class Shell
{
    public function __construct(
        private Navigation $navigation,
        private StaffDirectory $staff,
        private Branches $branches,
        private BranchContext $context,
        private StationMode $stationMode,
    ) {}

    /** Le poste d'accueil partagé sur lequel la session est ouverte, s'il y en a un. */
    public function station(): ?StationView
    {
        return $this->stationMode->current();
    }

    /** @return list<MenuEntry> */
    public function main(): array
    {
        return $this->entries(NavSection::Main);
    }

    /** @return list<MenuEntry> */
    public function settings(): array
    {
        return $this->entries(NavSection::Settings);
    }

    public function settingsActive(): bool
    {
        if (request()->routeIs('settings.index')) {
            return true;
        }

        foreach ($this->settings() as $entry) {
            if ($entry->active) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{name: string, initials: string, role: string}|null
     */
    public function person(): ?array
    {
        $id = Auth::id();
        $contact = is_int($id) ? $this->staff->contact($id) : null;
        if ($contact === null) {
            return null;
        }

        $roles = $this->staff->rolesIn($contact->id, $this->context->id());

        return [
            'name' => $contact->name,
            'initials' => self::initials($contact->name),
            'role' => $roles === [] ? '' : Translate::text('identity::identity.roles.'.$roles[0]->value),
        ];
    }

    /** Succursale courante, jour et heure sur place : « Calavi · mercredi 10 décembre · 18 h 42 ». */
    public function context(): string
    {
        $id = $this->context->id();
        $place = $id === null
            ? Translate::text('shell::shell.header.all_branches')
            : ($this->branches->names([$id])[$id] ?? '');
        // Vue consolidée : l'heure de la première succursale (les clubs d'une organisation partagent
        // en général un fuseau), sinon celle de l'installation.
        $reference = $id ?? ($this->branches->activeIds()[0] ?? null);
        $timezone = ($reference === null ? null : $this->branches->timezone($reference)) ?? (string) config('app.timezone');
        $now = CarbonImmutable::now($timezone)->settings(['locale' => app()->getLocale()])
            ->isoFormat(Translate::text('shell::shell.header.datetime'));

        return $place === '' ? $now : $place.' · '.$now;
    }

    public static function initials(string $name): string
    {
        $words = preg_split('/[\s\-]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(fn (string $w): string => mb_strtoupper(mb_substr($w, 0, 1)), array_slice($words, 0, 2));

        return implode('', $letters);
    }

    /** @return list<MenuEntry> */
    private function entries(NavSection $section): array
    {
        $items = $this->navigation->visible($section, fn (array $abilities): bool => Gate::any($abilities));

        return array_values(array_map(
            fn (NavItem $item): MenuEntry => new MenuEntry(
                $item->key,
                Translate::text($item->label),
                route($item->route),
                $item->icon,
                request()->routeIs($item->activePattern()),
                $item->badge === null ? null : (($item->badge)() ?: null),
                $item->description === null ? null : Translate::text($item->description),
            ),
            array_filter($items, fn (NavItem $item): bool => Route::has($item->route)),
        ));
    }
}
