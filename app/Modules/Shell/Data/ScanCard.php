<?php

declare(strict_types=1);

namespace App\Modules\Shell\Data;

use App\Modules\Shell\Enums\ScanResult;

/**
 * La fiche qui s'affiche après un scan : le verdict, le client et les gestes utiles.
 */
final readonly class ScanCard
{
    /**
     * @param  list<ScanFact>  $facts
     * @param  list<ScanAction>  $actions
     * @param  list<string>  $notes  Notes « à savoir » : à lire avant de laisser entrer.
     * @param  list<string>  $warnings  Pièces à renouveler (« Carte étudiant a expiré le 3 déc. »).
     * @param  array{total: int, left: int}|null  $sessions  séances du carnet, en points
     * @param  string|null  $info  le conseil du moment (« Plus qu'une séance : proposez un carnet »)
     * @param  string  $infoTone  warning, success ou neutral
     * @param  string|null  $foot  la règle à connaître, en petit sous les gestes
     * @param  string|null  $verdict  le verdict d'accès (AccessVerdict), noté au journal des refus
     */
    public function __construct(
        public string $code,
        public ScanResult $result,
        public string $headline,
        public ?string $name = null,
        public ?string $initials = null,
        public ?string $subtitle = null,
        public array $facts = [],
        public array $actions = [],
        public ?string $photoUrl = null,
        public ?string $partner = null,
        public ?string $partnerColor = null,
        public array $notes = [],
        public array $warnings = [],
        public ?int $personId = null,
        public ?array $sessions = null,
        public ?string $info = null,
        public string $infoTone = 'neutral',
        public ?string $foot = null,
        public ?string $verdict = null,
    ) {}

    /**
     * La même fiche, le gérant prévenu : le conseil devient « Le gérant est prévenu » et le bouton
     * disparaît.
     */
    public function alerted(string $info): self
    {
        return new self(
            $this->code,
            $this->result,
            $this->headline,
            $this->name,
            $this->initials,
            $this->subtitle,
            $this->facts,
            array_values(array_filter($this->actions, fn (ScanAction $a): bool => $a->call !== 'alertManager')),
            $this->photoUrl,
            $this->partner,
            $this->partnerColor,
            $this->notes,
            $this->warnings,
            $this->personId,
            $this->sessions,
            $info,
            'success',
            $this->foot,
            $this->verdict,
        );
    }
}
