<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Organization\Actions\ResetSetting;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Data\OutCategory;
use App\Modules\Sales\Enums\CashOutCategory;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Queries\OutCategories;
use App\Support\I18n\TranslatableText;
use Illuminate\Support\Str;

/**
 * Réglages › Caisse › Journée de caisse (direction) : ajouter, retirer ou remettre une catégorie de
 * sortie, pour toutes les salles ou pour une salle (qui part alors de la liste de toutes les salles).
 * « Autre » ne se retire pas. Les sorties déjà notées gardent leur catégorie : elles en portent le nom.
 */
final readonly class ChangeOutCategories
{
    public function __construct(
        private OutCategories $categories,
        private UpdateSetting $update,
        private ResetSetting $reset,
    ) {}

    /**
     * Ajoute une catégorie, avant « Autre ». Un nom qui est celui d'une catégorie de NOGYM retirée la remet.
     */
    public function add(?int $branchId, string $name, string $locale, ?int $by = null): OutCategory
    {
        $name = (string) preg_replace('/\s+/u', ' ', trim($name));
        if (mb_strlen($name) < OutCategories::NAME_MIN || mb_strlen($name) > OutCategories::NAME_MAX) {
            throw SaleRefused::because('cash_category_name', ['max' => OutCategories::NAME_MAX]);
        }
        $list = $this->categories->effective($branchId);
        $same = fn (string $label): bool => mb_strtolower($label) === mb_strtolower($name);
        foreach ($list as $category) {
            if ($same($category->label($locale))) {
                throw SaleRefused::because('cash_category_exists', ['name' => $category->label($locale)]);
            }
        }
        if (count($list) >= OutCategories::MAX) {
            throw SaleRefused::because('cash_category_full', ['max' => OutCategories::MAX]);
        }
        $added = null;
        foreach (OutCategories::removed($list) as $builtIn) {
            if ($same($builtIn->label($locale))) {
                $added = OutCategory::builtIn($builtIn);
            }
        }
        $added ??= OutCategory::custom($this->newKey($list), TranslatableText::of([$locale => $name]));
        $this->handle($branchId, $this->beforeOther($list, $added), $by);

        return $added;
    }

    /** Remet une catégorie de NOGYM retirée, avant « Autre ». */
    public function restore(?int $branchId, CashOutCategory $category, ?int $by = null): void
    {
        $list = $this->categories->effective($branchId);
        if (! in_array($category, OutCategories::removed($list), true)) {
            return;
        }
        if (count($list) >= OutCategories::MAX) {
            throw SaleRefused::because('cash_category_full', ['max' => OutCategories::MAX]);
        }
        $this->handle($branchId, $this->beforeOther($list, OutCategory::builtIn($category)), $by);
    }

    public function remove(?int $branchId, string $key, ?int $by = null): void
    {
        if ($key === CashOutCategory::Other->value) {
            throw SaleRefused::because('cash_category_keep_other');
        }
        $list = $this->categories->effective($branchId);
        $left = array_values(array_filter($list, fn (OutCategory $c): bool => $c->key !== $key));
        if (count($left) === count($list)) {
            return;
        }
        $this->handle($branchId, $left, $by);
    }

    /** La salle reprend la liste de toutes les salles. */
    public function forget(int $branchId, ?int $by = null): void
    {
        $this->reset->handle(OutCategories::KEY, SettingScope::Branch, $branchId, $by);
    }

    /**
     * Enregistre la liste telle quelle : « Autre » en dernier, pas de doublon, pas plus que le maximum.
     * Une liste identique à celle qu'on reprendrait n'est pas gardée : la salle suit à nouveau toutes
     * les salles (et toutes les salles, NOGYM).
     *
     * @param  list<OutCategory>  $list
     */
    public function handle(?int $branchId, array $list, ?int $by = null): void
    {
        $keys = array_map(fn (OutCategory $c): string => $c->key, $list);
        if (count($list) > OutCategories::MAX) {
            throw SaleRefused::because('cash_category_full', ['max' => OutCategories::MAX]);
        }
        if (end($keys) !== CashOutCategory::Other->value || count(array_unique($keys)) !== count($keys)) {
            throw SaleRefused::because('cash_category_keep_other');
        }
        $scope = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        $value = OutCategories::encode($list);
        if ($value === OutCategories::encode($this->categories->inherited($branchId))) {
            $this->reset->handle(OutCategories::KEY, $scope, $branchId, $by);

            return;
        }
        $this->update->handle(OutCategories::KEY, $value, $scope, $branchId, $by);
    }

    /**
     * @param  list<OutCategory>  $list
     * @return list<OutCategory>
     */
    private function beforeOther(array $list, OutCategory $added): array
    {
        $rest = array_values(array_filter($list, fn (OutCategory $c): bool => $c->key !== CashOutCategory::Other->value));

        return [...$rest, $added, OutCategory::builtIn(CashOutCategory::Other)];
    }

    /**
     * @param  list<OutCategory>  $list
     */
    private function newKey(array $list): string
    {
        $taken = array_map(fn (OutCategory $c): string => $c->key, $list);
        do {
            $key = 'c'.Str::lower(Str::random(8));
        } while (in_array($key, $taken, true) || preg_match('/^c[a-z0-9]{8}$/', $key) !== 1);

        return $key;
    }
}
