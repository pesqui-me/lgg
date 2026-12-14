<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Exceptions\PossibleDuplicates;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\DuplicateFinder;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Crée une fiche client et lui donne son code (préfixe réglable + numéro sur 6 chiffres).
 * Refuse si une fiche ressemble déjà beaucoup, sauf confirmation explicite, et refuse un
 * parrain qui n'existe pas (ou plus : fiche fusionnée). Une remarque saisie devient une note du
 * journal (la colonne people.notes n'est plus écrite depuis le module 1).
 */
final readonly class RegisterClient
{
    public function __construct(
        private NormalizeClient $normalize,
        private DuplicateFinder $duplicates,
        private Branches $branches,
        private Settings $settings,
    ) {}

    public function handle(ClientInput $input, ?int $by = null, bool $confirmedNotDuplicate = false): Person
    {
        $data = $this->normalize->handle($input);
        if ($input->homeBranchId !== null && ! $this->branches->exists($input->homeBranchId)) {
            throw ClientRefused::because('unknown_branch');
        }
        if ($input->referrerId !== null && ! Person::query()->whereKey($input->referrerId)->whereNull('merged_into_id')->exists()) {
            throw ClientRefused::because('unknown_referrer');
        }

        if (! $confirmedNotDuplicate) {
            $matches = $this->duplicates->find($data['first_name'], $data['last_name'], $data['phone'], $data['email'], $data['birth_date']);
            if ($matches->isNotEmpty()) {
                throw new PossibleDuplicates($matches);
            }
        }

        $prefix = mb_strtoupper(trim((string) $this->settings->get('clients.code_prefix')));

        $note = $input->notes !== null ? trim($input->notes) : '';

        return DB::transaction(function () use ($data, $by, $prefix, $note): Person {
            $person = Person::query()->create($data + ['created_by' => $by]);
            $person->code = $prefix.str_pad((string) $person->id, 6, '0', STR_PAD_LEFT);
            $person->save();
            // Une remarque saisie à l'inscription devient la première note du journal.
            if ($note !== '') {
                ClientNote::query()->create([
                    'person_id' => $person->id,
                    'body' => mb_substr($note, 0, AddClientNote::MAX_LENGTH),
                    'created_by' => $by,
                ]);
            }

            return $person;
        });
    }
}
