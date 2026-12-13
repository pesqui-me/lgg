<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Queries\EndingRights;
use App\Modules\Organization\Contracts\Branding;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Relances : les clients dont l'abonnement finit bientôt (ou vient de finir), avec de quoi les
 * appeler, leur écrire sur WhatsApp et renouveler en un geste.
 */
#[Layout('layouts::admin')]
final class Renewals extends Component
{
    /** Périodes proposées : aujourd'hui, les 7 prochains jours, les 7 derniers jours (déjà fini). */
    public const array PERIODS = ['aujourdhui', 'semaine', 'expires'];

    #[Url(as: 'periode', except: 'semaine')]
    public string $period = 'semaine';

    public function mount(): void
    {
        abort_unless(Gate::allows('entitlements.view'), 403);

        if (! in_array($this->period, self::PERIODS, true)) {
            $this->period = 'semaine';
        }
    }

    public function render(EndingRights $ending, Clients $clients, BranchContext $context, Branding $branding): View
    {
        $branchId = $context->id();
        $rows = [];
        $locale = app()->getLocale();

        if ($branchId !== null) {
            $today = $ending->today($branchId);
            [$from, $to] = match ($this->period) {
                'aujourdhui' => [$today, $today],
                'expires' => [$today->subDays(HomeRenewals::DAYS), $today->subDay()],
                default => [$today, $today->addDays(HomeRenewals::DAYS)],
            };

            $rights = $ending->between($branchId, $from, $to);
            $cards = $clients->findMany(array_map(fn ($r): int => $r->personId, $rights));
            $club = $branding->current()->name;
            $canSell = Gate::allows('sales.sell') && Route::has('sales.create');

            foreach ($rights as $right) {
                $card = $cards[$right->personId] ?? null;
                if ($card === null) {
                    continue;
                }

                $firstName = explode(' ', $card->name)[0];
                $date = $right->endsOn->settings(['locale' => $locale])->isoFormat('D MMMM');
                $message = Translate::text($right->daysLeft < 0 ? 'entitlements::entitlements.renewals.message_ended' : 'entitlements::entitlements.renewals.message', [
                    'name' => $firstName, 'offer' => $right->offerName, 'date' => $date, 'club' => $club,
                ]);

                $rows[] = [
                    'key' => $right->entitlementId,
                    'name' => $card->name,
                    'code' => $card->code,
                    'initials' => self::initials($card->name),
                    'offer' => $right->offerName,
                    'date' => $date,
                    'when' => self::when($right->daysLeft),
                    'tone' => $right->daysLeft <= 0 ? 'danger' : ($right->daysLeft <= 2 ? 'warning' : 'neutral'),
                    'phone' => $card->phone,
                    'tel' => $card->phone === null ? null : 'tel:'.preg_replace('/[^\d+]/', '', $card->phone),
                    'whatsapp' => self::whatsapp($card->phone, $message),
                    'message' => $message,
                    'client' => route('clients.show', $card->publicId),
                    'renew' => $canSell ? route('sales.create', ['client' => $card->code]) : null,
                ];
            }
        }

        return view('entitlements::livewire.renewals', [
            'rows' => $rows,
            'periods' => self::PERIODS,
        ])->title(Translate::text('entitlements::entitlements.renewals.title'));
    }

    /** « aujourd'hui », « dans 3 jours », « fini depuis 2 jours ». */
    private static function when(int $daysLeft): string
    {
        return match (true) {
            $daysLeft === 0 => Translate::text('entitlements::entitlements.renewals.when_today'),
            $daysLeft > 0 => trans_choice('entitlements::entitlements.renewals.when_in', $daysLeft, ['count' => $daysLeft]),
            default => trans_choice('entitlements::entitlements.renewals.when_ago', -$daysLeft, ['count' => -$daysLeft]),
        };
    }

    /**
     * Lien WhatsApp, seulement pour un numéro au format international (+229…, 00229…) : sans
     * indicatif, on ne peut pas deviner le pays. L'indicatif par défaut viendra avec le module Clients.
     */
    private static function whatsapp(?string $phone, string $message): ?string
    {
        if ($phone === null) {
            return null;
        }

        $phone = trim($phone);
        if (! str_starts_with($phone, '+') && ! str_starts_with($phone, '00')) {
            return null;
        }

        $digits = ltrim((string) preg_replace('/\D/', '', $phone), '0');

        return strlen($digits) < 8 ? null : 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }

    private static function initials(string $name): string
    {
        $words = preg_split('/[\s\-]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_map(fn (string $w): string => mb_strtoupper(mb_substr($w, 0, 1)), array_slice($words, 0, 2)));
    }
}
