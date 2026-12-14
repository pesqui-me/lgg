<?php

declare(strict_types=1);

namespace App\Modules\Shell\Livewire;

use App\Modules\Shell\Queries\CommandSearch;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * La barre de commande : Ctrl+K (ou la loupe) l'ouvre partout. On y tape un nom, un téléphone,
 * un code client ou un numéro de vente ; elle propose aussi les gestes et les écrans utiles.
 * La touche « ? » montre les raccourcis.
 */
final class CommandBar extends Component
{
    public string $term = '';

    public function updatedTerm(): void
    {
        $this->term = mb_substr($this->term, 0, CommandSearch::MAX_LENGTH);
    }

    public function render(CommandSearch $search): View
    {
        return view('shell::livewire.command-bar', [
            'groups' => $search->run($this->term),
            'shortcuts' => $search->shortcuts(),
        ]);
    }
}
