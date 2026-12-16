<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\LedgerEntry;
use Carbon\CarbonImmutable;

/**
 * Ce qu'une personne garde « en main », fermeture par fermeture. Les sorties partent du plus ancien :
 * ce qui reste d'une remise dit depuis quand l'argent est gardé.
 */
final readonly class HeldCash
{
    /**
     * Les remises encore (en partie) en main, de la plus ancienne à la plus récente.
     *
     * @return list<array{entry: LedgerEntry, left: int}>
     */
    public function batches(Account $account): array
    {
        $entries = LedgerEntry::query()->where('account_id', $account->id)
            ->orderBy('occurred_at')->orderBy('id')->get();
        $in = [];
        $out = 0;
        foreach ($entries as $entry) {
            if ($entry->amount_minor > 0 && $entry->kind !== EntryKind::Reversal) {
                $in[] = ['entry' => $entry, 'left' => $entry->amount_minor];
            } else {
                $out -= $entry->amount_minor;
            }
        }
        $kept = [];
        foreach ($in as $batch) {
            $used = min($out, $batch['left']);
            $out -= $used;
            if ($batch['left'] - $used > 0) {
                $kept[] = ['entry' => $batch['entry'], 'left' => $batch['left'] - $used];
            }
        }

        return $kept;
    }

    /**
     * Depuis combien de jours le plus ancien argent est gardé, en jours du calendrier de la salle
     * (remis lundi soir, mercredi matin : 2 jours) ; null : plus rien en main.
     */
    public function days(Account $account, string $timezone, CarbonImmutable $now): ?int
    {
        $since = $this->since($account);
        if ($since === null) {
            return null;
        }

        return (int) $since->setTimezone($timezone)->startOfDay()->diffInDays($now->setTimezone($timezone)->startOfDay());
    }

    /** Depuis quand le plus ancien argent est gardé ; null : plus rien en main. */
    public function since(Account $account): ?CarbonImmutable
    {
        return ($this->batches($account)[0] ?? null)['entry']->occurred_at ?? null;
    }
}
