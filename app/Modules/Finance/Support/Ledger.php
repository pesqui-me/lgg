<?php

declare(strict_types=1);

namespace App\Modules\Finance\Support;

use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\EntryKind;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\LedgerEntry;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;

/**
 * Écrit dans le registre, une seule fois par opération : une source déjà rangée sur un compte n'est
 * jamais comptée deux fois. Tient aussi le compte « À ranger » de chaque salle, créé à la demande.
 */
final readonly class Ledger
{
    public function __construct(private Settings $settings) {}

    public function currency(): string
    {
        return (string) $this->settings->get('organization.currency');
    }

    /**
     * @param  array{source_type?: string|null, source_id?: int|null, label?: string|null, note?: string|null, group?: string|null, by?: int|null}  $extra
     */
    public function post(Account $account, EntryKind $kind, int $amountMinor, string $currency, CarbonImmutable $at, ?int $branchId, array $extra = []): LedgerEntry
    {
        return LedgerEntry::query()->create([
            'account_id' => $account->id,
            'branch_id' => $branchId,
            'kind' => $kind,
            'amount_minor' => $amountMinor,
            'currency' => $currency,
            'occurred_at' => $at->utc(),
            'source_type' => $extra['source_type'] ?? null,
            'source_id' => $extra['source_id'] ?? null,
            'label' => isset($extra['label']) ? mb_substr($extra['label'], 0, 160) : null,
            'note' => isset($extra['note']) ? mb_substr($extra['note'], 0, 255) : null,
            'group' => $extra['group'] ?? null,
            'created_by' => $extra['by'] ?? null,
        ]);
    }

    public function alreadyPosted(string $sourceType, int $sourceId): bool
    {
        return LedgerEntry::query()->where('source_type', $sourceType)->where('source_id', $sourceId)->exists();
    }

    /** Le compte « À ranger » de la salle : ce qui arrive sans compte choisi y attend la direction. */
    public function unsorted(int $branchId): Account
    {
        return Account::query()->firstOrCreate(
            ['branch_id' => $branchId, 'unsorted' => true],
            ['kind' => AccountKind::Other, 'currency' => $this->currency(), 'managers_see' => true],
        );
    }
}
