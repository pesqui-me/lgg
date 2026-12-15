<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\BranchCard;
use App\Modules\Sales\Actions\SaveDiscountLimit;
use App\Modules\Sales\Actions\SaveReceiptSetting;
use App\Modules\Sales\Actions\SaveTabRule;
use App\Modules\Sales\Data\Receipt;
use App\Modules\Sales\Data\ReceiptLayout;
use App\Modules\Sales\Enums\ReceiptFormat;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Presenters\AmountInWords;
use App\Modules\Sales\Queries\DiscountLimits;
use App\Modules\Sales\Queries\ReceiptSettings;
use App\Modules\Sales\Queries\TabRules;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Réglages › Caisse (direction) : le reçu et les remises, pour toutes les salles ou pour une salle. Chaque champ
 * s'enregistre en quittant la case ; vide, il reprend la valeur de toutes les salles. L'aperçu
 * montre le reçu tel qu'il sortira de l'imprimante.
 */
#[Layout('layouts::admin')]
final class SalesSettings extends Component
{
    private const string ABILITY = 'sales.configure';

    /** Null : toutes les salles. */
    public ?int $branchId = null;

    public string $name = '';

    public string $taxId = '';

    public string $phone = '';

    public string $footer = '';

    public string $notice = '';

    public string $error = '';

    /** Le champ refusé : son message s'affiche sous la case. */
    public string $errorField = '';

    public function mount(ReceiptSettings $receipts): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->readOwn($receipts);
    }

    public function pick(?int $branchId, Branches $branches, ReceiptSettings $receipts): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        abort_if($branchId !== null && ! $branches->exists($branchId), 404);
        $this->branchId = $branchId;
        $this->reset('notice', 'error');
        $this->readOwn($receipts);
    }

    /** Un champ de texte : enregistré en quittant la case. */
    public function updated(string $property, SaveReceiptSetting $save, ReceiptSettings $receipts): void
    {
        if (in_array($property, ['name', 'taxId', 'phone', 'footer'], true)) {
            $this->save($property, $this->{$property}, $save, $receipts);
        }
    }

    public function pickFormat(string $format, SaveReceiptSetting $save, ReceiptSettings $receipts): void
    {
        abort_if(ReceiptFormat::tryFrom($format) === null, 404);
        $this->save('format', $format, $save, $receipts);
    }

    public function switchEmail(SaveReceiptSetting $save, ReceiptSettings $receipts): void
    {
        $now = $receipts->own($this->branchId, app()->getLocale())['email'] ?? $receipts->inherited($this->branchId, app()->getLocale())['email'];
        $this->save('email', ! $now, $save, $receipts);
    }

    /** « Comme toutes les salles » : ce champ de la salle reprend la valeur commune. */
    public function inherit(string $field, SaveReceiptSetting $save, ReceiptSettings $receipts): void
    {
        abort_unless(in_array($field, SaveReceiptSetting::fields(), true), 404);
        $this->save($field, null, $save, $receipts);
    }

    /** Remises : la part de l'accueil (free) ou le plafond avec le code du gérant (max). */
    public function pickDiscountLimit(string $field, int $percent, SaveDiscountLimit $save): void
    {
        abort_unless(in_array($field, ['free', 'max'], true), 404);
        $this->saveDiscount($field, $percent, $save);
    }

    /** « Comme toutes les salles » pour une valeur de remise. */
    public function inheritDiscount(string $field, SaveDiscountLimit $save): void
    {
        abort_unless(in_array($field, ['free', 'max'], true), 404);
        $this->saveDiscount($field, null, $save);
    }

    /** Ardoise : l'autoriser ou non dans la salle. */
    public function switchTab(SaveTabRule $save, TabRules $rules): void
    {
        $this->saveTab('enabled', ! $rules->effective($this->branchId)['enabled'], $save);
    }

    /** Ardoise : le plafond par client (limit) ou le rappel au client après N jours (remind). */
    public function pickTabRule(string $field, int $value, SaveTabRule $save): void
    {
        abort_unless(in_array($field, ['limit', 'remind'], true), 404);
        $this->saveTab($field, $value, $save);
    }

    /** « Comme toutes les salles » pour une règle de l'ardoise. */
    public function inheritTab(string $field, SaveTabRule $save): void
    {
        abort_unless(in_array($field, ['enabled', 'limit', 'remind'], true), 404);
        $this->saveTab($field, null, $save);
    }

    /** Toute la salle reprend les réglages communs : le reçu, les remises et l'ardoise. */
    public function forget(SaveReceiptSetting $save, SaveDiscountLimit $discounts, SaveTabRule $tabs, ReceiptSettings $receipts): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        if ($this->branchId === null) {
            return;
        }
        $save->forget($this->branchId, $this->actorId());
        $discounts->forget($this->branchId, $this->actorId());
        $tabs->forget($this->branchId, $this->actorId());
        $this->readOwn($receipts);
        $this->reset('error', 'errorField');
        $this->notice = Translate::text('sales::sales.receipt_settings.forgotten');
    }

    public function render(Branches $branches, ReceiptSettings $receipts, Settings $settings, DiscountLimits $limits, TabRules $tabRules): View
    {
        $discountOwn = $limits->own($this->branchId);
        $tabOwn = $tabRules->own($this->branchId);
        $tab = $tabRules->effective($this->branchId);
        $currency = (string) $settings->get('organization.currency');
        $discounts = $limits->effective($this->branchId);
        $choices = fn (array $base, int $current): array => collect([...$base, $current])->unique()->sort()->values()->all();
        $locale = app()->getLocale();
        $list = $branches->directory();
        $own = $receipts->own($this->branchId, $locale);
        $inherited = $receipts->inherited($this->branchId, $locale);
        $branch = $this->branchId !== null ? collect($list)->firstWhere('id', $this->branchId) : null;
        $format = ReceiptFormat::fromSetting($own['format'] ?? $inherited['format']);

        return view('sales::livewire.settings', [
            'branches' => $list,
            'branch' => $branch instanceof BranchCard ? $branch : null,
            'own' => $own,
            'inherited' => $inherited,
            'format' => $format,
            'formats' => ReceiptFormat::cases(),
            'email' => $own['email'] ?? $inherited['email'],
            'overridden' => $this->branchId !== null && array_filter([...array_values($own), ...array_values($discountOwn), ...array_values($tabOwn)], fn (mixed $v): bool => $v !== null && $v !== '') !== [],
            'tab' => $tab,
            'tabOwn' => $tabOwn,
            'tabLimits' => array_map(fn (int $minor): array => ['value' => $minor, 'label' => Money::of($minor, $currency)->format($locale)], collect([...TabRules::limitChoices($currency), $tab['limit']])->unique()->sort()->values()->all()),
            'tabDays' => collect([...TabRules::REMIND_CHOICES, $tab['remind']])->unique()->sort()->values()->all(),
            'discounts' => $discounts,
            'discountOwn' => $discountOwn,
            'discountChoices' => ['free' => $choices(DiscountLimits::FREE_CHOICES, $discounts['free']), 'max' => $choices(DiscountLimits::MAX_CHOICES, $discounts['max'])],
            'preview' => $this->preview($format, $own, $inherited, $branch instanceof BranchCard ? $branch : ($list[0] ?? null), $locale, $currency),
            'limits' => ['name' => SaveReceiptSetting::NAME_MAX, 'taxId' => SaveReceiptSetting::TAX_ID_MAX, 'phone' => SaveReceiptSetting::PHONE_MAX, 'footer' => SaveReceiptSetting::FOOTER_MAX],
        ])->title(Translate::text('sales::sales.receipt_settings.title'));
    }

    /**
     * @param  'enabled'|'limit'|'remind'  $field
     */
    private function saveTab(string $field, bool|int|null $value, SaveTabRule $save): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->reset('notice', 'error', 'errorField');
        try {
            $save->handle($this->branchId, $field, $value, $this->actorId());
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'tab_'.$field;

            return;
        }
        $this->notice = Translate::text('sales::sales.receipt_settings.saved');
    }

    /**
     * @param  'free'|'max'  $field
     */
    private function saveDiscount(string $field, ?int $percent, SaveDiscountLimit $save): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->reset('notice', 'error', 'errorField');
        try {
            $save->handle($this->branchId, $field, $percent, $this->actorId());
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = $field;

            return;
        }
        $this->notice = Translate::text('sales::sales.receipt_settings.saved');
    }

    private function save(string $field, string|bool|null $value, SaveReceiptSetting $save, ReceiptSettings $receipts): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->reset('notice', 'error', 'errorField');
        try {
            $save->handle($this->branchId, $field, $value, app()->getLocale(), $this->actorId());
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = $field;

            return;
        }
        $this->readOwn($receipts);
        $this->notice = Translate::text('sales::sales.receipt_settings.saved');
    }

    private function readOwn(ReceiptSettings $receipts): void
    {
        $own = $receipts->own($this->branchId, app()->getLocale());
        $this->name = $own['name'];
        $this->taxId = $own['taxId'];
        $this->phone = $own['phone'];
        $this->footer = $own['footer'];
    }

    /**
     * Un reçu d'exemple avec les réglages en cours : une formule et deux bouteilles d'eau.
     *
     * @param  array{format: string|null, name: string, taxId: string, phone: string, footer: string, email: bool|null}  $own
     * @param  array{format: string, name: string, taxId: string, phone: string, footer: string, email: bool}  $inherited
     */
    private function preview(ReceiptFormat $format, array $own, array $inherited, ?BranchCard $branch, string $locale, string $currency): Receipt
    {
        $currency = preg_match('/^[A-Z]{3}$/', $currency) === 1 ? $currency : 'XOF';
        $unit = 10 ** Money::of(0, $currency)->currency->minorDigits;
        $plan = Money::of(17_500 * $unit, $currency);
        $water = Money::of(300 * $unit, $currency);
        $total = Money::of($plan->amountMinor + 2 * $water->amountMinor, $currency);
        $pick = fn (string $mine, string $common): string => $mine !== '' ? $mine : $common;
        $phone = $pick($pick($own['phone'], $inherited['phone']), (string) ($branch->phone ?? ''));

        return new Receipt(
            layout: new ReceiptLayout($format, $pick($own['name'], $inherited['name']), (string) ($branch->name ?? ''), $phone, $pick($own['taxId'], $inherited['taxId']), $pick($own['footer'], $inherited['footer']), false),
            saleId: '',
            reference: ($branch->code ?? 'CAL').'-000418',
            when: now()->settings(['locale' => $locale])->isoFormat('L HH:mm'),
            cashier: '',
            client: Translate::text('sales::sales.receipt_settings.sample.client'),
            clientEmail: null,
            lines: [
                ['label' => Translate::text('sales::sales.receipt_settings.sample.plan'), 'amount' => $plan->format($locale), 'sub' => []],
                ['label' => Translate::text('sales::sales.receipt_settings.sample.product'), 'amount' => Money::of(2 * $water->amountMinor, $currency)->format($locale), 'sub' => [Translate::text('sales::sales.show.qty_unit', ['qty' => 2, 'price' => $water->format($locale)])]],
            ],
            adjustments: [],
            total: $total->format($locale),
            payments: [['label' => Translate::text('sales::sales.receipt_settings.sample.payment'), 'amount' => $total->format($locale)]],
            rest: '',
            words: AmountInWords::sentence($total, $locale),
            refunded: false,
            cancelled: false,
            prints: 0,
            link: '',
            approver: '',
            locale: $locale,
        );
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
