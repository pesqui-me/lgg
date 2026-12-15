<?php

declare(strict_types=1);

namespace App\Support\Offers;

use Carbon\CarbonImmutable;

/**
 * Ce que la caisse doit savoir d'un client pour lui proposer les offres : s'il est nouveau, s'il a
 * déjà pris sa découverte, et jusqu'à quand son abonnement court (pour enchaîner « à la suite »).
 */
final readonly class HolderStanding
{
    public function __construct(
        /** Jamais eu d'abonnement ni de carnet (une découverte ou une séance ne comptent pas). */
        public bool $isNew = true,
        /** Jour (AAAA-MM-JJ) où il a commencé sa découverte ; null s'il ne l'a pas prise. */
        public ?string $trialOn = null,
        /** Dernier jour couvert par ses abonnements en cours ou à venir ; null s'il n'en a pas. */
        public ?string $coveredUntil = null,
        /**
         * Les périodes couvertes par ses abonnements en cours ou à venir, fusionnées et dans l'ordre :
         * de quoi compter les jours perdus ou non couverts d'un début choisi.
         *
         * @var list<array{0: string, 1: string}>
         */
        public array $coverage = [],
        /** Le nom de l'abonnement qui finit le dernier (« Mensuel musculation »). */
        public ?string $lastOffer = null,
    ) {}

    /** Le premier jour d'un abonnement pris « à la suite » ; null s'il n'y a rien à enchaîner. */
    public function nextStart(string $today): ?string
    {
        if ($this->coveredUntil === null || $this->coveredUntil < $today) {
            return null;
        }

        return CarbonImmutable::parse($this->coveredUntil)->addDay()->toDateString();
    }

    /** Jours déjà payés, à partir de ce début, qu'un nouvel abonnement chevaucherait (jours perdus). */
    public function overlapFrom(string $startsOn): int
    {
        $days = 0;
        foreach ($this->coverage as [$from, $to]) {
            if ($to < $startsOn) {
                continue;
            }
            $first = max($from, $startsOn);
            $days += (int) CarbonImmutable::parse($first)->diffInDays(CarbonImmutable::parse($to)) + 1;
        }

        return $days;
    }

    /**
     * La période sans abonnement entre aujourd'hui (ou la fin de ce qui est payé) et ce début :
     * [premier jour, dernier jour], ou null s'il n'y a pas de trou.
     *
     * @return array{0: string, 1: string}|null
     */
    public function gapBefore(string $startsOn, string $today): ?array
    {
        $from = $today;
        foreach ($this->coverage as [$start, $end]) {
            if ($start > $from || $end < $from) {
                continue;
            }
            $from = CarbonImmutable::parse($end)->addDay()->toDateString();
        }
        if ($from >= $startsOn) {
            return null;
        }

        return [$from, CarbonImmutable::parse($startsOn)->subDay()->toDateString()];
    }
}
