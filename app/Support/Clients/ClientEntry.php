<?php

declare(strict_types=1);

namespace App\Support\Clients;

use Carbon\CarbonImmutable;

/**
 * Une entrée en salle telle que l'accueil la voit : quel droit l'a permise, et pour un carnet,
 * quelle séance a été comptée et combien il en reste.
 */
final readonly class ClientEntry
{
    /**
     * @param  string  $id  identifiant public de l'entrée
     * @param  int|null  $session  numéro de la séance comptée (« séance 4 sur 10 ») ; null pour un abonnement
     * @param  int|null  $sessionsTotal  séances du carnet
     * @param  int|null  $sessionsLeft  séances restantes après celle-ci
     * @param  CarbonImmutable|null  $validUntil  dernier jour du droit (null = sans fin)
     * @param  bool  $repeat  la carte a été relue moins de 15 minutes après : rien de plus n'est compté
     */
    public function __construct(
        public string $id,
        public int $personId,
        public string $offerName,
        public CarbonImmutable $enteredAt,
        public CarbonImmutable $undoUntil,
        public bool $counted,
        public ?int $session = null,
        public ?int $sessionsTotal = null,
        public ?int $sessionsLeft = null,
        public ?CarbonImmutable $validUntil = null,
        public ?CarbonImmutable $undoneAt = null,
        public bool $repeat = false,
    ) {}

    /** La même entrée, relue par une carte repassée dans les 15 minutes. */
    public function asRepeat(): self
    {
        return new self($this->id, $this->personId, $this->offerName, $this->enteredAt, $this->undoUntil, $this->counted,
            $this->session, $this->sessionsTotal, $this->sessionsLeft, $this->validUntil, $this->undoneAt, true);
    }

    /** L'accueil peut encore l'annuler seul. */
    public function undoable(?CarbonImmutable $now = null): bool
    {
        return $this->undoneAt === null && ($now ?? CarbonImmutable::now())->lte($this->undoUntil);
    }
}
