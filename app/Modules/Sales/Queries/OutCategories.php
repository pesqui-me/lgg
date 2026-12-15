<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Data\OutCategory;
use App\Modules\Sales\Enums\CashOutCategory;
use App\Support\I18n\TranslatableText;

/**
 * Les catégories proposées pour une sortie de caisse (Réglages › Caisse, direction), pour toutes les
 * salles ou pour une salle. Sans réglage : les six de NOGYM. « Autre » reste toujours, en dernier.
 * Le réglage est une liste JSON : {"key": "transport"} ou {"key": "c…", "name": {"fr": "…"}}.
 */
final readonly class OutCategories
{
    public const string KEY = 'sales.cash_out_categories';

    /** Au plus autant de catégories : la liste tient sur l'écran de la sortie. */
    public const int MAX = 12;

    public const int NAME_MIN = 2;

    public const int NAME_MAX = 40;

    public function __construct(private Settings $settings) {}

    /**
     * Ce que l'accueil voit en notant une sortie dans la salle.
     *
     * @return list<OutCategory>
     */
    public function forBranch(int $branchId): array
    {
        return self::parse((string) $this->settings->get(self::KEY, $branchId));
    }

    /**
     * La liste réglée à ce niveau (toutes les salles : null), null si elle vient d'au-dessus.
     *
     * @return list<OutCategory>|null
     */
    public function own(?int $branchId): ?array
    {
        $at = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        $resolved = $this->settings->resolve(self::KEY, $branchId);

        return $resolved->source === $at && is_string($resolved->value) && $resolved->value !== '' ? self::parse($resolved->value) : null;
    }

    /**
     * Ce qu'on reprend si on ne change rien : pour une salle, la liste de toutes les salles ; pour
     * toutes les salles, celle de NOGYM.
     *
     * @return list<OutCategory>
     */
    public function inherited(?int $branchId): array
    {
        return $branchId === null ? self::defaults() : self::parse((string) $this->settings->get(self::KEY));
    }

    /**
     * @return list<OutCategory>
     */
    public function effective(?int $branchId): array
    {
        return $this->own($branchId) ?? $this->inherited($branchId);
    }

    /**
     * Les six catégories de NOGYM, dans leur ordre.
     *
     * @return list<OutCategory>
     */
    public static function defaults(): array
    {
        return array_map(fn (CashOutCategory $c): OutCategory => OutCategory::builtIn($c), CashOutCategory::cases());
    }

    /**
     * Lit le réglage. Une valeur vide ou illisible redonne la liste de NOGYM ; « Autre » est remise
     * en dernier si elle manque ; les doublons et ce qui dépasse le maximum sont ignorés.
     *
     * @return list<OutCategory>
     */
    public static function parse(string $json): array
    {
        $decoded = $json !== '' ? json_decode($json, true) : null;
        if (! is_array($decoded)) {
            return self::defaults();
        }
        $list = [];
        foreach ($decoded as $entry) {
            $key = is_array($entry) ? ($entry['key'] ?? null) : null;
            if (! is_string($key) || isset($list[$key]) || $key === CashOutCategory::Other->value) {
                continue;
            }
            $builtIn = CashOutCategory::tryFrom($key);
            $name = is_array($entry['name'] ?? null) ? TranslatableText::of($entry['name']) : null;
            if ($builtIn !== null) {
                $list[$key] = OutCategory::builtIn($builtIn);
            } elseif (preg_match('/^c[a-z0-9]{6,12}$/', $key) === 1 && $name !== null && ! $name->isEmpty()) {
                $list[$key] = OutCategory::custom($key, $name);
            }
        }

        return [...array_slice(array_values($list), 0, self::MAX - 1), OutCategory::builtIn(CashOutCategory::Other)];
    }

    /**
     * @param  list<OutCategory>  $list
     */
    public static function encode(array $list): string
    {
        return json_encode(array_map(fn (OutCategory $c): array => $c->toArray(), $list), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Les catégories de NOGYM retirées de la liste : on peut les remettre.
     *
     * @param  list<OutCategory>  $list
     * @return list<CashOutCategory>
     */
    public static function removed(array $list): array
    {
        $keys = array_map(fn (OutCategory $c): string => $c->key, $list);

        return array_values(array_filter(CashOutCategory::cases(), fn (CashOutCategory $c): bool => ! in_array($c->value, $keys, true)));
    }
}
