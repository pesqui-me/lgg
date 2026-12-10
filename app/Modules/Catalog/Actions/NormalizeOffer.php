<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Support\I18n\TranslatableText;

/**
 * Vérifie et normalise une offre saisie ; commun à la création et à la modification.
 */
final readonly class NormalizeOffer
{
    /**
     * @return array<string, mixed>
     *
     * @throws InvalidOffer
     */
    public function handle(OfferInput $input): array
    {
        $code = strtoupper(trim($input->code));
        if (preg_match('/^[A-Z0-9][A-Z0-9_-]{0,39}$/', $code) !== 1) {
            throw InvalidOffer::because('code_format', 'code');
        }

        $name = TranslatableText::of($input->name);
        if ($name->isEmpty()) {
            throw InvalidOffer::because('name_required', 'name');
        }

        $kind = $input->kind;
        if ($kind->needsDuration() && ($input->durationValue === null || $input->durationValue < 1 || $input->durationUnit === null)) {
            throw InvalidOffer::because('duration_required', 'durationValue');
        }
        if ($kind->needsSessions() && ($input->sessions === null || $input->sessions < 1)) {
            throw InvalidOffer::because('sessions_required', 'sessions');
        }

        return [
            'code' => $code,
            'name' => $name,
            'description' => TranslatableText::of($input->description),
            'kind' => $kind,
            'duration_value' => $kind->needsDuration() ? $input->durationValue : null,
            'duration_unit' => $kind->needsDuration() ? $input->durationUnit : null,
            'sessions' => $kind->needsSessions() ? $input->sessions : null,
            'all_branches_access' => $input->allBranchesAccess,
            'is_public' => $input->isPublic,
            'sort_order' => max(0, $input->sortOrder),
        ];
    }
}
