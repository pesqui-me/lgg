<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\IssueCardToken;
use App\Modules\Clients\Actions\RecordCardDelivery;
use App\Modules\Clients\Enums\CardMethod;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\MemberCards;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Branding;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Cartes de membre d'un ou plusieurs clients (depuis la fiche ou la sélection de la liste) :
 * format (imprimante à cartes ou planche A4), photo, planche entamée, impression et envoi
 * WhatsApp. Les réglages se font dans le navigateur ; seules l'impression et l'envoi passent
 * par le serveur, pour garder la trace.
 */
#[Layout('layouts::admin')]
final class MemberCardsPage extends Component
{
    /** @var list<string> */
    #[Locked]
    public array $ids = [];

    public bool $truncated = false;

    public function mount(IssueCardToken $tokens): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        [$this->ids, $this->truncated] = MemberCards::ids((string) request()->query('c', ''));

        // Le lien de la carte sur téléphone doit exister avant l'aperçu (QR du verso, WhatsApp).
        foreach ($this->people() as $person) {
            $tokens->handle($person);
        }
    }

    public function print(string $format, bool $photo, int $start, bool $back, RecordCardDelivery $record, BranchContext $context): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $method = CardMethod::tryFrom($format);
        abort_unless($method !== null && $method->isPrint(), 422);
        $people = $this->people();
        if ($people === []) {
            return;
        }
        $start = $method === CardMethod::Sheet ? $start : 1;
        $by = auth()->id();
        try {
            $record->handle($people, $method, $context->id(), is_int($by) ? $by : null, $start);
        } catch (ClientRefused $e) {
            $this->addError('print', $e->getMessage());

            return;
        }

        $this->redirect(route('clients.cards.print', [
            'c' => implode(',', array_map(fn (Person $p): string => $p->public_id, $people)),
            'format' => $method->value,
            'photo' => (int) $photo,
            'start' => $start,
            'back' => (int) $back,
        ]));
    }

    /** WhatsApp vient de s'ouvrir avec le lien de la carte : on le note sur la fiche. */
    public function sent(string $publicId, RecordCardDelivery $record, BranchContext $context): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $person = collect($this->people())->first(fn (Person $p): bool => $p->public_id === $publicId);
        abort_if($person === null, 404);
        $by = auth()->id();
        $record->handle([$person], CardMethod::WhatsApp, $context->id(), is_int($by) ? $by : null);
    }

    public function render(MemberCards $cards, Branding $branding, BranchContext $context, Branches $branches): View
    {
        $people = $this->people();
        $branchId = $context->id();

        return view('clients::livewire.cards', [
            'cards' => $cards->for($people),
            'brand' => $branding->current(),
            'defaults' => $cards->defaults($context->id()),
            'branch' => $branchId === null ? null : ($branches->names([$branchId])[$branchId] ?? null),
        ])->title(Translate::text('clients::clients.cards.title'));
    }

    /**
     * @return list<Person>
     */
    private function people(): array
    {
        return MemberCards::people($this->ids);
    }
}
