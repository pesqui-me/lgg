<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\BranchCard;
use App\Modules\Sales\Actions\SaveReceiptSetting;
use App\Modules\Sales\Data\Receipt;
use App\Modules\Sales\Data\ReceiptLayout;
use App\Modules\Sales\Enums\ReceiptFormat;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Presenters\AmountInWords;
use App\Modules\Sales\Queries\ReceiptSettings;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Réglages › Caisse (direction) : le reçu, pour toutes les salles ou pour une salle. Chaque champ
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

    /** Toute la salle reprend les réglages communs. */
    public function forget(SaveReceiptSetting $save, ReceiptSettings $receipts): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        if ($this->branchId === null) {
            return;
        }
        $save->forget($this->branchId, $this->actorId());
        $this->readOwn($receipts);
        $this->reset('error', 'errorField');
        $this->notice = Translate::text('sales::sales.receipt_settings.forgotten');
    }

    public function render(Branches $branches, ReceiptSettings $receipts, Settings $settings): View
    {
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
            'overridden' => $this->branchId !== null && array_filter($own, fn (mixed $v): bool => $v !== null && $v !== '') !== [],
            'preview' => $this->preview($format, $own, $inherited, $branch instanceof BranchCard ? $branch : ($list[0] ?? null), $locale, (string) $settings->get('organization.currency')),
            'limits' => ['name' => SaveReceiptSetting::NAME_MAX, 'taxId' => SaveReceiptSetting::TAX_ID_MAX, 'phone' => SaveReceiptSetting::PHONE_MAX, 'footer' => SaveReceiptSetting::FOOTER_MAX],
        ])->title(Translate::text('sales::sales.receipt_settings.title'));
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
