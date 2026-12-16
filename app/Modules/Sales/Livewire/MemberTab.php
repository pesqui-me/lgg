<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Queries\TabRules;
use App\Modules\Sales\Queries\Tabs;
use App\Modules\Sales\Queries\TabStatement;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * « Mon ardoise », sur le téléphone du client (page de sa carte, sans compte) : ce qu'il doit, sur
 * quel plafond, depuis quand, et ce qu'il a pris. Rien quand il n'a pas d'ardoise ouverte.
 */
final class MemberTab extends Component
{
    #[Locked]
    public string $token;

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    public function render(Clients $clients, Tabs $tabs, TabStatement $statement, TabRules $rules, Branches $branches): View
    {
        $client = $clients->byCardToken($this->token);
        $locale = app()->getLocale();
        $open = $client === null ? [] : $tabs->forPeople([$client->id])->all();
        $names = $open === [] ? [] : $branches->names(array_values(array_unique(array_map(fn (SaleTab $t): int => $t->branch_id, $open))));
        $several = count(array_unique(array_map(fn (SaleTab $t): int => $t->branch_id, $open))) > 1;

        return view('sales::livewire.member-tab', [
            'locale' => $locale,
            'tabs' => array_map(function (SaleTab $tab) use ($statement, $rules, $locale, $names, $several): array {
                $due = $tab->due();
                $limit = $rules->limit($tab->branch_id, $tab->currency);

                return [
                    'id' => $tab->public_id,
                    'due' => $due,
                    'limit' => $limit,
                    'percent' => $limit->isPositive() ? (int) min(100, intdiv($due->amountMinor * 100, $limit->amountMinor)) : 100,
                    'opened' => $statement->opened($tab, $locale),
                    'branch' => $several ? ($names[$tab->branch_id] ?? '') : '',
                    'rows' => array_reverse(array_values(array_filter($statement->rows($tab, $locale), fn (array $r): bool => ! $r['removed']))),
                    'payments' => $statement->payments($tab, $locale),
                ];
            }, $open),
        ]);
    }
}
