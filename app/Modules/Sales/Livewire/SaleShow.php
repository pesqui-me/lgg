<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Sales\Actions\AddSalePayment;
use App\Modules\Sales\Actions\CancelInvoice;
use App\Modules\Sales\Actions\CancelSale;
use App\Modules\Sales\Actions\EmailInvoice;
use App\Modules\Sales\Actions\EmailSaleReceipt;
use App\Modules\Sales\Actions\IssueInvoice;
use App\Modules\Sales\Actions\RefundSaleLines;
use App\Modules\Sales\Data\InvoiceCustomer;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\RefundRequest;
use App\Modules\Sales\Data\ReturnableLine;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleQuote;
use App\Modules\Sales\Queries\AcceptedMethods;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\BranchCodes;
use App\Modules\Sales\Queries\CashDrawers;
use App\Modules\Sales\Queries\Invoices;
use App\Modules\Sales\Queries\Quotes;
use App\Modules\Sales\Queries\ReceiptSheet;
use App\Modules\Sales\Queries\SaleHistory;
use App\Modules\Sales\Queries\SaleReturns;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Détail d'une vente : lignes, encaissements, historique ; annuler (le vendeur, 15 minutes) ou
 * rembourser tout ou partie, ligne par ligne (à l'accueil, avec le code d'un gérant) ; faire la
 * facture d'une entreprise, et l'avoir qui l'annule (le gérant).
 */
#[Layout('layouts::admin')]
final class SaleShow extends Component
{
    #[Locked]
    public string $publicId = '';

    public string $method = 'cash';

    public string $amount = '';

    public string $reference = '';

    /** Le tiroir « Rembourser » est ouvert. */
    public bool $refunding = false;

    /** @var array<int, int> ligne → quantité à rendre */
    public array $picks = [];

    /** @var list<int> produits abîmés : pas remis en stock */
    public array $damaged = [];

    public string $refundWhy = '';

    public string $refundOther = '';

    public string $refundMethod = '';

    public string $refundReference = '';

    public string $approverId = '';

    public string $approverPin = '';

    public string $approvalError = '';

    /** L'encadré « Annuler la vente » est ouvert. */
    public bool $cancelling = false;

    public string $cancelWhy = '';

    public string $cancelOther = '';

    public string $error = '';

    /** Le dernier retour fait sur cette page (bandeau de confirmation). */
    public string $doneRefund = '';

    /** Le reçu vient de partir par e-mail, à cette adresse. */
    public string $emailedTo = '';

    /** Le tiroir « Facture pour une entreprise » est ouvert. */
    public bool $invoicing = false;

    /** L'entreprise choisie parmi celles proposées (son rang), ou -1 : une autre. */
    public int $company = -1;

    public string $invoiceName = '';

    public string $invoiceTaxId = '';

    public string $invoiceAddress = '';

    public string $invoiceEmail = '';

    public string $invoiceError = '';

    /** L'encadré « Faire un avoir » est ouvert (le gérant). */
    public bool $crediting = false;

    public string $creditWhy = '';

    /** La dernière facture ou le dernier avoir émis sur cette page (bandeau de confirmation). */
    public string $doneInvoice = '';

    /** La facture vient de repartir par e-mail, à cette adresse. */
    public string $invoiceSentTo = '';

    public function mount(string $sale, AcceptedMethods $methods): void
    {
        abort_unless(Gate::allows('sales.view'), 403);
        // Le cloisonnement s'applique : la vente d'une autre succursale n'est pas trouvée.
        $found = $this->sale($sale);
        $this->publicId = $found->public_id;
        $this->method = $methods->first($found->branch_id)->value;
    }

    public function pay(AddSalePayment $add, CashDrawers $drawers): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->error = '';
        $sale = $this->sale($this->publicId);
        if ($this->method === PaymentMethod::Cash->value && $this->drawerMissing($sale, $drawers)) {
            $this->error = __('sales::sales.errors.drawer_needed');

            return;
        }
        try {
            $minor = Money::fromDecimal($this->amount, $sale->currency)->amountMinor;
            $add->handle($sale, new PaymentInput(PaymentMethod::from($this->method), $minor, $this->reference), $this->actor());
            $this->amount = '';
            $this->reference = '';
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
        } catch (InvalidArgumentException) {
            $this->error = __('sales::sales.errors.amount_unreadable');
        }
    }

    /** Ouvre le tiroir : une seule ligne à rendre est cochée d'office ; l'argent sort par où il est entré. */
    public function openRefund(SaleReturns $returns): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $sale = $this->sale($this->publicId);
        $open = array_filter($returns->lines($sale), fn (ReturnableLine $l): bool => ! $l->isDone());
        $this->reset('picks', 'damaged', 'refundWhy', 'refundOther', 'refundReference', 'approverId', 'approverPin', 'approvalError', 'error', 'cancelling', 'crediting', 'invoicing');
        if (count($open) === 1) {
            $line = array_values($open)[0];
            $this->picks = [$line->id => $line->left()];
        }
        $first = $sale->payments->first(fn ($p): bool => $p->amount_minor > 0 && $p->method !== PaymentMethod::Online);
        $this->refundMethod = $first !== null ? $first->method->value : PaymentMethod::Cash->value;
        $this->refunding = true;
    }

    public function closeRefund(): void
    {
        $this->refunding = false;
    }

    public function toggleLine(int $lineId, SaleReturns $returns): void
    {
        $line = $returns->lines($this->sale($this->publicId))[$lineId] ?? null;
        if ($line === null || $line->isDone()) {
            return;
        }
        if (($this->picks[$lineId] ?? 0) > 0) {
            unset($this->picks[$lineId]);
        } else {
            $this->picks[$lineId] = $line->left();
        }
    }

    public function moreLine(int $lineId, SaleReturns $returns): void
    {
        $line = $returns->lines($this->sale($this->publicId))[$lineId] ?? null;
        if ($line !== null && $line->product) {
            $this->picks[$lineId] = min($line->left(), ($this->picks[$lineId] ?? 0) + 1);
        }
    }

    public function lessLine(int $lineId): void
    {
        if (($this->picks[$lineId] ?? 0) > 1) {
            $this->picks[$lineId]--;
        }
    }

    /** Produit abîmé : il ne revient pas dans le stock. */
    public function toggleStock(int $lineId): void
    {
        $this->damaged = in_array($lineId, $this->damaged, true)
            ? array_values(array_diff($this->damaged, [$lineId]))
            : [...$this->damaged, $lineId];
    }

    public function pickWhy(string $key): void
    {
        $why = RefundReason::tryFrom($key);
        $this->refundWhy = $why !== null && in_array($why, RefundReason::forRefund(), true) ? $why->value : '';
    }

    public function pickRefundMethod(string $method): void
    {
        $picked = PaymentMethod::tryFrom($method);
        if ($picked !== null && in_array($picked, PaymentMethod::desk(), true)) {
            $this->refundMethod = $picked->value;
        }
    }

    public function refund(RefundSaleLines $refund, StaffApprovals $approvals, SaleReturns $returns, CashDrawers $drawers): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->error = '';
        $this->approvalError = '';
        $sale = $this->sale($this->publicId);
        $why = RefundReason::tryFrom($this->refundWhy);
        if ($why === null) {
            $this->error = __('sales::sales.errors.refund_why_required');

            return;
        }
        $out = $returns->moneyOut($sale, $returns->value($sale, array_map(intval(...), $this->picks)));
        if ($out > 0 && $this->refundMethod === PaymentMethod::Cash->value && $this->drawerMissing($sale, $drawers)) {
            $this->error = __('sales::sales.errors.drawer_needed');

            return;
        }
        $approvedBy = null;
        if (! Gate::allows('sales.refund')) {
            $approvedBy = (int) $this->approverId;
            if (! array_key_exists($approvedBy, $approvals->approvers($sale->branch_id, 'sales.refund'))) {
                $this->approvalError = __('sales::sales.desk.change.pick_manager');

                return;
            }
            try {
                $approvals->approve($approvedBy, $this->approverPin, $sale->branch_id, 'sales.refund');
            } catch (StationRefused $e) {
                $this->approvalError = $e->getMessage();
                $this->approverPin = '';

                return;
            }
        }
        try {
            $done = $refund->handle($sale, new RefundRequest(
                quantities: array_map(intval(...), $this->picks),
                reason: $why,
                reasonText: $this->refundOther,
                method: PaymentMethod::tryFrom($this->refundMethod),
                reference: $this->refundReference,
                damaged: array_map(intval(...), $this->damaged),
                approvedBy: $approvedBy,
            ), $this->actor());
            $this->doneRefund = $done->public_id;
            $this->refunding = false;
            $this->reset('picks', 'damaged', 'refundWhy', 'refundOther', 'refundReference', 'approverPin');
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
            $this->approverPin = '';
        }
    }

    public function openCancel(): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->reset('cancelWhy', 'cancelOther', 'error', 'crediting');
        $this->cancelling = true;
    }

    public function pickCancelWhy(string $key): void
    {
        $why = RefundReason::tryFrom($key);
        $this->cancelWhy = $why !== null && in_array($why, RefundReason::forCancel(), true) ? $why->value : '';
    }

    public function cancel(CancelSale $cancel, CashDrawers $drawers): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->error = '';
        $why = RefundReason::tryFrom($this->cancelWhy);
        if ($why === null) {
            $this->error = __('sales::sales.errors.refund_why_required');

            return;
        }
        $sale = $this->sale($this->publicId);
        $cash = (int) $sale->payments()->where('method', PaymentMethod::Cash->value)->sum('amount_minor');
        if ($cash > 0 && $this->drawerMissing($sale, $drawers)) {
            $this->error = __('sales::sales.errors.drawer_needed');

            return;
        }
        try {
            $done = $cancel->handle($sale, $why, $this->cancelOther, $this->actor());
            $this->doneRefund = $done->public_id;
            $this->cancelling = false;
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
        }
    }

    /** Envoie (ou renvoie) le reçu au client par e-mail. */
    public function emailReceipt(EmailSaleReceipt $email): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->emailedTo = $email->handle($this->sale($this->publicId), asked: true) ?? '';
    }

    /** Ouvre le tiroir de la facture : l'entreprise déjà facturée pour ce client est choisie d'office. */
    public function openInvoice(Invoices $invoices): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->reset('invoiceName', 'invoiceTaxId', 'invoiceAddress', 'invoiceEmail', 'invoiceError', 'crediting', 'refunding', 'cancelling', 'invoiceSentTo');
        $this->pickCompany($invoices->suggestions($this->sale($this->publicId)) !== [] ? 0 : -1, $invoices);
        $this->invoicing = true;
    }

    public function closeInvoice(): void
    {
        $this->invoicing = false;
    }

    /** Une entreprise proposée : ses champs sont repris (modifiables) ; -1 : une autre, tout est à taper. */
    public function pickCompany(int $index, Invoices $invoices): void
    {
        $this->invoiceError = '';
        $picked = $invoices->suggestions($this->sale($this->publicId))[$index] ?? null;
        if ($picked === null) {
            $this->company = -1;
            $this->reset('invoiceName', 'invoiceTaxId', 'invoiceAddress', 'invoiceEmail');

            return;
        }
        $this->company = $index;
        ['name' => $this->invoiceName, 'taxId' => $this->invoiceTaxId, 'address' => $this->invoiceAddress, 'email' => $this->invoiceEmail] = $picked['customer']->toArray();
    }

    public function issueInvoice(IssueInvoice $issue): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->invoiceError = '';
        try {
            $invoice = $issue->handle($this->sale($this->publicId), $this->customer(), $this->actor());
            $this->doneInvoice = $invoice->public_id;
            $this->invoicing = false;
        } catch (SaleRefused $e) {
            $this->invoiceError = $e->getMessage();
        }
    }

    /** Renvoie la facture en cours à la comptabilité de l'entreprise. */
    public function emailInvoice(EmailInvoice $email, Invoices $invoices): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $active = $invoices->active($this->sale($this->publicId));
        $this->invoiceSentTo = $active !== null ? ($email->handle($active) ?? '') : '';
    }

    public function openCredit(): void
    {
        abort_unless(Gate::allows('sales.refund'), 403);
        $this->reset('creditWhy', 'invoiceError', 'cancelling');
        $this->crediting = true;
    }

    /** L'avoir : la facture en cours est annulée, une nouvelle peut être faite. */
    public function creditInvoice(CancelInvoice $cancel, Invoices $invoices): void
    {
        abort_unless(Gate::allows('sales.refund'), 403);
        $this->invoiceError = '';
        $active = $invoices->active($this->sale($this->publicId));
        if ($active === null) {
            $this->crediting = false;

            return;
        }
        try {
            $credit = $cancel->handle($active, $this->creditWhy, $this->actor());
            $this->doneInvoice = $credit->public_id;
            $this->crediting = false;
            $this->creditWhy = '';
        } catch (SaleRefused $e) {
            $this->invoiceError = $e->getMessage();
        }
    }

    public function render(Clients $clients, BranchCodes $codes, BranchClock $clock, StaffDirectory $directory, ReceiptSheet $sheet, EmailSaleReceipt $email, SaleReturns $returns, SaleHistory $history, StaffApprovals $approvals, Invoices $invoices): View
    {
        $sale = $this->sale($this->publicId)->load(['lines', 'payments', 'planChange', 'prints', 'refunds.lines', 'tab', 'invoices']);
        $tz = $clock->timezone($sale->branch_id);
        $locale = app()->getLocale();
        $names = $directory->names(array_values(array_filter([$sale->planChange?->approved_by, $sale->discount_approved_by, $sale->brought_by, $sale->created_by])));
        $client = $sale->person_id !== null ? $clients->findById($sale->person_id) : null;
        $emailTo = $email->address($sale);
        $lines = $returns->lines($sale);
        $canSell = Gate::allows('sales.sell');
        $canRefund = Gate::allows('sales.refund');
        $until = $returns->cancelUntil($sale);
        $actor = $this->actor();
        $invoice = $invoices->active($sale);

        return view('sales::livewire.show', [
            'sale' => $sale,
            'saleRef' => $sale->reference($codes->code($sale->branch_id)),
            'branch' => $codes->card($sale->branch_id),
            'client' => $client,
            'status' => $sale->status(),
            'at' => $sale->created_at->setTimezone($tz),
            'tz' => $tz,
            'seller' => $names[$sale->created_by ?? 0] ?? '',
            // Encaisser : les moyens que la salle prend. Rembourser : l'argent peut repartir par le moyen qui a servi.
            'methods' => app(AcceptedMethods::class)->forBranch($sale->branch_id),
            'refundMethods' => PaymentMethod::desk(),
            // Sur l'ardoise : la vente se règle depuis l'ardoise du client, pas ici.
            'canPay' => $canSell && $sale->tab_id === null,
            'tabUrl' => $sale->tab !== null ? route('tabs.index', ['ardoise' => $sale->tab->public_id]) : null,
            'canSell' => $canSell,
            'canRefund' => $canRefund,
            'locale' => $locale,
            'printUrl' => route('sales.receipt', ['sale' => $sale->public_id, 'imprimer' => 1]),
            'whatsApp' => $sheet->whatsApp($sale, $locale),
            'emailTo' => $emailTo,
            // Changement de formule : qui l'a confirmé (gérant ou direction).
            'approver' => $names[$sale->planChange->approved_by ?? 0] ?? '',
            // Remise au-delà de la part de l'accueil : le gérant qui l'a accordée (pas le vendeur lui-même).
            'discountBy' => $sale->discount_approved_by !== null && $sale->discount_approved_by !== $sale->created_by ? ($names[$sale->discount_approved_by] ?? '') : '',
            'broughtBy' => $names[$sale->brought_by ?? 0] ?? '',
            'fromQuote' => $sale->quote_id !== null && ($quote = SaleQuote::query()->find($sale->quote_id)) !== null
                ? ['reference' => app(Quotes::class)->reference($quote), 'url' => route('sales.quote', $quote->public_id)]
                : null,
            'returned' => $this->returnedByLine($lines),
            'history' => $history->for($sale, $tz, $locale, $emailTo),
            'refundable' => $canSell && array_filter($lines, fn (ReturnableLine $l): bool => ! $l->isDone()) !== [],
            'canCancel' => $canSell && $returns->cancelRefusal($sale, $actor) === null,
            'cancelUntil' => $until->setTimezone($tz)->settings(['locale' => $locale])->isoFormat('LT'),
            'cancelPassed' => CarbonImmutable::now()->greaterThanOrEqualTo($until),
            'cancelReasons' => RefundReason::forCancel(),
            'drawer' => $this->refunding ? $this->drawer($sale, $lines, $returns, $approvals, $client?->name, $locale) : null,
            'done' => $this->doneRefund !== '' ? $sale->refunds->firstWhere('public_id', $this->doneRefund) : null,
            'doneLabels' => $sale->lines->pluck('label', 'id')->all(),
            // Facture : une seule en cours par vente ; un avoir l'annule (le gérant) et en permet une nouvelle.
            'branchCode' => $codes->code($sale->branch_id),
            'invoice' => $invoice,
            'canInvoice' => $canSell && $invoice === null && $invoices->net($sale) > 0,
            'invoiceOutdated' => $invoice !== null && $invoices->outdated($sale, $invoice),
            'invoiceDrawer' => $this->invoicing ? [
                'suggestions' => $invoices->suggestions($sale),
                'paper' => $invoices->preview($sale, $this->customer()),
                'first' => $client !== null ? ($client->firstName !== '' ? $client->firstName : $client->name) : '',
            ] : null,
            'doneInvoiceDoc' => $this->doneInvoice !== '' ? $sale->invoices->firstWhere('public_id', $this->doneInvoice) : null,
        ]);
    }

    /**
     * Ce que le tiroir montre : les lignes à cocher, ce que vaut la sélection, l'argent qui sort
     * et, à l'accueil, les gérants qui peuvent taper leur code.
     *
     * @param  array<int, ReturnableLine>  $lines
     * @return array<string, mixed>
     */
    private function drawer(Sale $sale, array $lines, SaleReturns $returns, StaffApprovals $approvals, ?string $clientName, string $locale): array
    {
        $rows = [];
        $picks = [];
        foreach ($lines as $id => $line) {
            if ($line->isDone()) {
                continue;
            }
            $qty = min($line->left(), (int) ($this->picks[$id] ?? 0));
            $picks[$id] = $qty;
            $rows[] = [
                'line' => $line,
                'qty' => $qty,
                'on' => $qty > 0,
                'amount' => Money::of($returns->valueOf($line, $qty > 0 ? $qty : $line->left(), $sale->currency), $sale->currency)->format($locale),
                'restock' => ! in_array($id, $this->damaged, true),
                'note' => $line->offer ? $this->offerNote($sale, $line, $clientName, $locale) : '',
            ];
        }
        $value = $returns->value($sale, $picks);
        $out = $returns->moneyOut($sale, $value);
        $base = (int) $sale->lines->reject(fn ($l): bool => $l->isRegistrationFee())->sum('total_minor');

        return [
            'rows' => $rows,
            'value' => Money::of($value, $sale->currency),
            'out' => Money::of($out, $sale->currency),
            'any' => $value > 0 || array_filter($picks) !== [],
            'discountPct' => $sale->discount_minor > 0 && $base > 0 && $sale->total_minor > 0 ? intdiv($sale->discount_minor * 200 + $base, $base * 2) : 0,
            'reasons' => RefundReason::forRefund(),
            'needsCode' => ! Gate::allows('sales.refund'),
            'approvers' => Gate::allows('sales.refund') ? [] : $approvals->approvers($sale->branch_id, 'sales.refund'),
            'methodHint' => $out <= 0 ? 'none' : ($this->refundMethod === PaymentMethod::Cash->value ? 'cash' : 'other'),
            'client' => $clientName,
        ];
    }

    /** Ce que devient la formule rendue : annulée, et, pour un changement, l'ancienne retrouve ses jours. */
    private function offerNote(Sale $sale, ReturnableLine $line, ?string $clientName, string $locale): string
    {
        $today = CarbonImmutable::now()->toDateString();
        $starts = $line->startsOn;
        $note = match (true) {
            $starts === null => __('sales::sales.refund.offer_cancelled'),
            $starts->toDateString() > $today => __('sales::sales.refund.offer_future', ['date' => $starts->settings(['locale' => $locale])->isoFormat('ddd D MMM')]),
            default => __('sales::sales.refund.offer_running', ['date' => $starts->settings(['locale' => $locale])->isoFormat('ddd D MMM')]),
        };
        if ($sale->planChange !== null) {
            $note .= ' '.__('sales::sales.refund.offer_change_back', ['old' => $sale->planChange->offer_name]);
        }

        return $note;
    }

    /**
     * Ce qui est déjà rendu de chaque ligne de la vente.
     *
     * @param  array<int, ReturnableLine>  $lines
     * @return array<int, array{count: int, all: bool}>
     */
    private function returnedByLine(array $lines): array
    {
        $out = [];
        foreach ($lines as $id => $line) {
            if ($line->returned > 0) {
                $out[$id] = ['count' => $line->returned, 'all' => $line->isDone()];
            }
        }

        return $out;
    }

    private function customer(): InvoiceCustomer
    {
        return new InvoiceCustomer($this->invoiceName, $this->invoiceTaxId, $this->invoiceAddress, $this->invoiceEmail);
    }

    private function actor(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }

    private function sale(string $publicId): Sale
    {
        return Sale::query()->where('public_id', $publicId)->firstOrFail();
    }

    /** Des espèces entrent ou sortent du tiroir : il faut que la caisse de la personne soit ouverte. */
    private function drawerMissing(Sale $sale, CashDrawers $drawers): bool
    {
        return $drawers->idFor($sale->branch_id, $this->actor()) === null;
    }
}
