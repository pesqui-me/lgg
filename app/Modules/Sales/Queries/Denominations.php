<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

/**
 * Les billets et les pièces proposés au comptage du tiroir, selon la devise de l'organisation, en
 * unités mineures, du plus grand au plus petit. Une devise inconnue se compte en tapant le total.
 * Une coupure a une clé : « b » pour un billet, « p » pour une pièce (le franc CFA a les deux à 500).
 */
final class Denominations
{
    /** @var array<string, array{notes: list<int>, coins: list<int>}> */
    private const array BY_CURRENCY = [
        // Franc CFA de la BCEAO (Bénin, Côte d'Ivoire, Sénégal, Togo…).
        'XOF' => ['notes' => [10_000, 5_000, 2_000, 1_000, 500], 'coins' => [500, 250, 200, 100, 50, 25, 10, 5]],
        // Franc CFA de la BEAC (Cameroun, Gabon, Congo…).
        'XAF' => ['notes' => [10_000, 5_000, 2_000, 1_000, 500], 'coins' => [500, 100, 50, 25, 10, 5, 2, 1]],
        'EUR' => ['notes' => [20_000, 10_000, 5_000, 2_000, 1_000, 500], 'coins' => [200, 100, 50, 20, 10, 5, 2, 1]],
    ];

    /**
     * Les coupures de la devise, billets puis pièces ; liste vide pour une devise inconnue.
     *
     * @return list<array{key: string, value: int, note: bool}>
     */
    public static function for(string $currency): array
    {
        $known = self::BY_CURRENCY[strtoupper($currency)] ?? null;
        if ($known === null) {
            return [];
        }

        return array_merge(
            array_map(fn (int $v): array => ['key' => 'b'.$v, 'value' => $v, 'note' => true], $known['notes']),
            array_map(fn (int $v): array => ['key' => 'p'.$v, 'value' => $v, 'note' => false], $known['coins']),
        );
    }

    /**
     * Le total d'un comptage (clé de coupure => nombre), ou null si une clé n'est pas une coupure de
     * la devise ou un nombre est hors limites.
     *
     * @param  array<string, int>  $counts
     */
    public static function total(string $currency, array $counts): ?int
    {
        $values = array_column(self::for($currency), 'value', 'key');
        if ($values === []) {
            return null;
        }
        $total = 0;
        foreach ($counts as $key => $n) {
            if (! isset($values[$key]) || $n < 0 || $n > 100_000) {
                return null;
            }
            $total += $values[$key] * $n;
        }

        return $total;
    }
}
