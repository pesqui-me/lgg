<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientHint;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ClientMatch;
use App\Modules\Clients\Models\Person;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    useLicence(['max_branches' => 1]);
    $branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    app(BranchContext::class)->set($branch->id);
    $register = fn (string $first, string $last, ?string $phone): Person => Person::query()->findOrFail(app(RegisterClient::class)->handle(new ClientInput($first, $last, $phone), confirmedNotDuplicate: true)->id);
    $this->koffi = $register('Koffi', 'Mensah', '+229 01 97 00 00 41');
    // Une mère et sa fille, au même téléphone.
    $this->mother = $register('Rachelle', 'Agbo', '+229 01 97 00 00 50');
    $this->daughter = $register('Mariam', 'Agbo', '+229 01 97 00 00 50');
    $this->fafa = $register('Fafa', 'Houénou', '+229 01 97 00 00 44');
    $this->fafa->forceFill(['legacy_code' => '2004513687214'])->save();
    $this->awa = $register('Awa', 'Dossou', '+229 01 97 00 00 42');
    $this->awaToo = $register('Awa', 'Dossou', '+229 01 97 00 00 43');
});

it('retrouve les fiches par code, ancien code, téléphone du même nom, puis nom dans le désordre', function (): void {
    $matches = app(Clients::class)->identify([
        'code' => new ClientHint(strtolower($this->koffi->code), null, 'Quelqu\'un d\'autre'),
        'legacy' => new ClientHint('2004513687214', null, null),
        'phone' => new ClientHint(null, '01 97 00 00 50', 'AGBO Mariam'),
        'phone_only' => new ClientHint(null, '0197000050', null),
        'phone_other_name' => new ClientHint(null, '0197000041', 'Ama Mensah'),
        'name' => new ClientHint(null, null, 'HOUENOU fafa (MJ)'),
        'homonyms' => new ClientHint(null, null, 'dossou  AWA'),
        'nobody' => new ClientHint('XX-404', '0196999999', 'Personne Inconnue'),
    ]);

    expect($matches['code'])->ids->toBe([$this->koffi->id])->how->toBe(ClientMatch::CODE)
        ->and($matches['legacy'])->ids->toBe([$this->fafa->id])->how->toBe(ClientMatch::CODE)
        ->and($matches['phone'])->ids->toBe([$this->daughter->id])->how->toBe(ClientMatch::PHONE)
        ->and($matches['phone_only']->ids)->toBe([$this->mother->id, $this->daughter->id])
        ->and($matches['phone_other_name'])->ids->toBe([])->how->toBe(ClientMatch::NONE)
        ->and($matches['name'])->ids->toBe([$this->fafa->id])->how->toBe(ClientMatch::NAME)
        ->and($matches['homonyms']->ids)->toBe([$this->awa->id, $this->awaToo->id])
        ->and($matches['homonyms']->single())->toBeNull()
        ->and($matches['code']->single())->toBe($this->koffi->id)
        ->and($matches['nobody']->ids)->toBe([]);
});

it('ne propose ni une fiche fusionnée ni une fiche effacée', function (): void {
    $this->awaToo->forceFill(['merged_into_id' => $this->awa->id])->save();
    $this->koffi->forceFill(['erased_at' => CarbonImmutable::now()])->save();

    $matches = app(Clients::class)->identify([
        'awa' => new ClientHint(null, null, 'Awa Dossou'),
        'koffi' => new ClientHint($this->koffi->code, null, null),
    ]);

    expect($matches['awa']->ids)->toBe([$this->awa->id])
        ->and($matches['koffi']->ids)->toBe([]);
});
