<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Support;

use App\Modules\Entitlements\Enums\ImportColumn;
use App\Support\Spreadsheet\CellDate;
use App\Support\Spreadsheet\CellText;
use Carbon\CarbonImmutable;

/**
 * Une ligne d'un fichier d'abonnements, lue : qui, quelle formule, quelles dates, quelle pause.
 * Une date vide vaut null ; une date illisible, false.
 */
final readonly class ImportLine
{
    private const array YES = ['oui', 'o', 'yes', 'y', 'ja', 'si', 'vrai', 'true', '1', 'x', '是'];

    /** Statuts d'un abonnement qui ne court plus (nogymv2 et usages courants). */
    private const array CLOSED = ['expired', 'expire', 'expiree', 'termine', 'terminee', 'fini', 'finie', 'cancelled', 'canceled', 'annule', 'annulee', 'suspended', 'suspendu', 'suspendue', 'abgelaufen', 'gekundigt', 'vencido', 'cancelado', 'suspendido', '已过期', '已取消'];

    public function __construct(
        public string $name,
        public string $code,
        public string $phone,
        public string $offer,
        public CarbonImmutable|false|null $startsOn,
        public CarbonImmutable|false|null $endsOn,
        public int|false|null $sessions,
        public CarbonImmutable|false|null $pausedFrom,
        public CarbonImmutable|false|null $resumesOn,
        public string $pauseReason,
        public bool $pausedFlag,
        public bool $closed,
    ) {}

    /**
     * @param  list<string>  $cells
     * @param  array<string, int>  $mapping
     */
    public static function read(array $cells, array $mapping): self
    {
        $cell = function (ImportColumn $field) use ($cells, $mapping): string {
            $column = $mapping[$field->value] ?? null;

            return is_int($column) ? trim((string) ($cells[$column] ?? '')) : '';
        };
        $name = $cell(ImportColumn::Name);
        if ($name === '' || $name === '-') {
            $name = trim($cell(ImportColumn::FirstName).' '.$cell(ImportColumn::LastName));
        }
        $sessions = $cell(ImportColumn::Sessions);
        $date = fn (ImportColumn $field): CarbonImmutable|false|null => ($raw = $cell($field)) === '-' ? null : CellDate::parse($raw);

        return new self(
            name: $name === '-' ? '' : $name,
            code: $cell(ImportColumn::Code),
            phone: $cell(ImportColumn::Phone),
            offer: $cell(ImportColumn::Offer),
            startsOn: $date(ImportColumn::StartsOn),
            endsOn: $date(ImportColumn::EndsOn),
            sessions: $sessions === '' ? null : (preg_match('/^\d{1,4}$/', $sessions) === 1 ? (int) $sessions : false),
            pausedFrom: $date(ImportColumn::PausedFrom),
            resumesOn: $date(ImportColumn::ResumesOn),
            pauseReason: ($reason = $cell(ImportColumn::PauseReason)) === '-' ? '' : mb_substr($reason, 0, 120),
            pausedFlag: in_array(CellText::simplify($cell(ImportColumn::Paused)), self::YES, true),
            closed: in_array(CellText::simplify($cell(ImportColumn::Status)), self::CLOSED, true),
        );
    }

    public function knowsWho(): bool
    {
        return $this->name !== '' || $this->code !== '' || $this->phone !== '';
    }

    public function hasPause(): bool
    {
        return $this->pausedFrom instanceof CarbonImmutable || $this->resumesOn instanceof CarbonImmutable;
    }

    /** « MENSUEL », « Mensuel » et « mensuel » sont la même formule. */
    public static function offerKey(string $offer): string
    {
        return CellText::simplify($offer);
    }
}
