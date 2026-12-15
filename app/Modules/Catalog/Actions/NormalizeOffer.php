<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Support\Clients\ClientEligibility;
use App\Support\I18n\TranslatableList;
use App\Support\I18n\TranslatableText;

/**
 * Vérifie et met en forme une offre saisie ; commun à la création et à la modification.
 * Les durées sont rangées de la plus courte à la plus longue.
 */
final readonly class NormalizeOffer
{
    public const int MAX_DURATIONS = 8;

    public const int DESCRIPTION_MAX = 80;

    /** Points forts : pas plus de 5, d'une ligne chacun. */
    public const int HIGHLIGHTS_MAX = 5;

    public const int HIGHLIGHT_MAX = 60;

    /**
     * @return array{
     *     attributes: array{name: TranslatableText, description: TranslatableText, highlights?: TranslatableList, kind: OfferKind, status: OfferStatus, all_branches_access: bool, allow_pause: bool, is_public: bool, convention_id: int|null},
     *     durations: list<array{value: int|null, unit: DurationUnit|null, sessions: int|null, prices: array<int, string>, publicId: string|null}>
     * }
     *
     * @throws InvalidOffer
     */
    public function handle(OfferInput $input): array
    {
        $name = TranslatableText::of($input->name);
        if ($name->isEmpty()) {
            throw InvalidOffer::because('name_required', 'name');
        }
        $description = $this->pitch($input->description);
        $highlights = $input->highlights !== null ? $this->highlights($input->highlights) : null;

        $kind = $input->kind;
        if ($input->durations === []) {
            throw InvalidOffer::because('durations_required', 'durations');
        }
        if (! $kind->hasSeveralDurations() && count($input->durations) > 1) {
            throw InvalidOffer::because('one_duration', 'durations');
        }
        if (count($input->durations) > self::MAX_DURATIONS) {
            throw InvalidOffer::because('too_many_durations', 'durations', ['max' => self::MAX_DURATIONS]);
        }

        $durations = [];
        $seen = [];
        foreach ($input->durations as $i => $duration) {
            $row = $this->duration($kind, $duration, $i);
            $key = $row['value'].'|'.$row['unit']?->value.'|'.$row['sessions'];
            if (isset($seen[$key])) {
                throw InvalidOffer::because('duration_twice', 'durations.'.$i);
            }
            $seen[$key] = true;
            $durations[] = $row;
        }
        usort($durations, fn (array $a, array $b): int => $this->length($a) <=> $this->length($b));

        // Une offre réservée à une convention se vend au comptoir, à ses membres seulement.
        $conventionId = $kind === OfferKind::Trial ? null : $input->conventionId;
        if ($conventionId !== null && app()->bound(ClientEligibility::class)
            && ! array_key_exists($conventionId, app(ClientEligibility::class)->conventions())) {
            throw InvalidOffer::because('convention_unknown', 'convention');
        }

        $attributes = [
            'name' => $name,
            'description' => $description,
            'kind' => $kind,
            'status' => $input->status,
            'all_branches_access' => $input->allBranchesAccess,
            'allow_pause' => $kind->canPause() && $input->allowPause,
            // Une offre réservée à une convention ne va jamais sur le site. La découverte peut y aller :
            // la commande en ligne vérifie que la personne est nouvelle (téléphone, e-mail).
            'is_public' => $conventionId === null && $input->isPublic,
            'convention_id' => $conventionId,
        ];
        if ($highlights !== null) {
            $attributes['highlights'] = $highlights;
        }

        return ['attributes' => $attributes, 'durations' => $durations];
    }

    /**
     * L'accroche, par langue : une phrase courte.
     *
     * @param  array<string, string>  $values
     *
     * @throws InvalidOffer
     */
    public function pitch(array $values): TranslatableText
    {
        $pitch = TranslatableText::of($values);
        foreach ($pitch->values as $text) {
            if (mb_strlen($text) > self::DESCRIPTION_MAX) {
                throw InvalidOffer::because('description_long', 'description', ['max' => self::DESCRIPTION_MAX]);
            }
        }

        return $pitch;
    }

    /**
     * Les points forts, par langue et dans l'ordre : 5 au plus, d'une ligne chacun.
     *
     * @param  array<string, list<string>>  $values
     *
     * @throws InvalidOffer
     */
    public function highlights(array $values): TranslatableList
    {
        $list = TranslatableList::of($values);
        foreach ($list->values as $lines) {
            if (count($lines) > self::HIGHLIGHTS_MAX) {
                throw InvalidOffer::because('highlights_many', 'highlights', ['max' => self::HIGHLIGHTS_MAX]);
            }
            foreach ($lines as $line) {
                if (mb_strlen($line) > self::HIGHLIGHT_MAX) {
                    throw InvalidOffer::because('highlight_long', 'highlights', ['max' => self::HIGHLIGHT_MAX]);
                }
            }
        }

        return $list;
    }

    /**
     * @return array{value: int|null, unit: DurationUnit|null, sessions: int|null, prices: array<int, string>, publicId: string|null}
     */
    private function duration(OfferKind $kind, DurationInput $input, int $index): array
    {
        $field = 'durations.'.$index;
        if ($kind->needsDuration() && ($input->durationValue === null || $input->durationValue < 1 || $input->durationValue > 999 || $input->durationUnit === null)) {
            throw InvalidOffer::because($kind === OfferKind::Pass ? 'validity_required' : 'duration_required', $field);
        }
        if ($kind->needsSessions() && ($input->sessions === null || $input->sessions < 1 || $input->sessions > 999)) {
            throw InvalidOffer::because('sessions_required', $field);
        }

        return [
            'value' => $kind->needsDuration() ? $input->durationValue : null,
            'unit' => $kind->needsDuration() ? $input->durationUnit : null,
            'sessions' => $kind->needsSessions() ? $input->sessions : null,
            'prices' => $input->prices,
            'publicId' => $input->publicId,
        ];
    }

    /**
     * @param  array{value: int|null, unit: DurationUnit|null, sessions: int|null}  $row
     */
    private function length(array $row): int
    {
        if ($row['sessions'] !== null) {
            return $row['sessions'];
        }

        return (int) $row['value'] * match ($row['unit']) {
            DurationUnit::Day, null => 1,
            DurationUnit::Week => 7,
            DurationUnit::Month => 30,
            DurationUnit::Year => 365,
        };
    }
}
