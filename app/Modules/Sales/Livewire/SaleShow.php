<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Sales\Actions\AddSalePayment;
use App\Modules\Sales\Actions\EmailSaleReceipt;
use App\Modules\Sales\Actions\RefundSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\BranchCodes;
use App\Modules\Sales\Queries\ReceiptSheet;
use App\Support\Money\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Détail d'une vente : lignes, droits ouverts, encaissements, reste à payer et remboursement.
 */
#[Layout('layouts::admin')]
final class SaleShow extends Component
{
    #[Locked]
    public string $publicId = '';

    public string $method = 'cash';

    public string $amount = '';

    public string $reference = '';

    public bool $refunding = false;

    public string $refundMethod = 'cash';

    public string $refundReason = '';

    public string $error = '';

    /** Le reçu vient de partir par e-mail, à cette adresse. */
    public string $emailedTo = '';

    public function mount(string $sale): void
    {
        abort_unless(Gate::allows('sales.view'), 403);
        // Le cloisonnement s'applique : la vente d'une autre succursale n'est pas trouvée.
        $this->publicId = $this->sale($sale)->public_id;
    }

    public function pay(AddSalePayment $add): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->error = '';
        $sale = $this->sale($this->publicId);
        try {
            $minor = Money::fromDecimal($this->amount, $sale->currency)->amountMinor;
            $id = auth()->id();
            $add->handle($sale, new PaymentInput(PaymentMethod::from($this->method), $minor, $this->reference), is_int($id) ? $id : null);
            $this->amount = '';
            $this->reference = '';
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
        } catch (InvalidArgumentException) {
            $this->error = __('sales::sales.errors.amount_unreadable');
        }
    }

    public function refund(RefundSale $refund): void
    {
        abort_unless(Gate::allows('sales.refund'), 403);
        $this->error = '';
        try {
            $id = auth()->id();
            $refund->handle($this->sale($this->publicId), PaymentMethod::from($this->refundMethod), $this->refundReason, is_int($id) ? $id : null);
            $this->refunding = false;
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

    public function render(Clients $clients, BranchCodes $codes, BranchClock $clock, StaffDirectory $directory, ReceiptSheet $sheet, EmailSaleReceipt $email): View
    {
        $sale = $this->sale($this->publicId)->load(['lines', 'payments', 'planChange', 'prints']);
        $tz = $clock->timezone($sale->branch_id);
        $names = $directory->names(array_values(array_filter([$sale->planChange?->approved_by, $sale->discount_approved_by, $sale->brought_by])));

        return view('sales::livewire.show', [
            'sale' => $sale,
            'saleRef' => $sale->reference($codes->code($sale->branch_id)),
            'branch' => $codes->card($sale->branch_id),
            'client' => $sale->person_id !== null ? $clients->findById($sale->person_id) : null,
            'status' => $sale->status(),
            'at' => $sale->created_at->setTimezone($tz),
            'tz' => $tz,
            'methods' => PaymentMethod::desk(),
            'canPay' => Gate::allows('sales.sell'),
            'canRefund' => Gate::allows('sales.refund'),
            'locale' => app()->getLocale(),
            // Changement de formule : qui l'a confirmé (gérant ou direction).
            'printUrl' => route('sales.receipt', ['sale' => $sale->public_id, 'imprimer' => 1]),
            'whatsApp' => $sheet->whatsApp($sale, app()->getLocale()),
            'emailTo' => $email->address($sale),
            'approver' => $names[$sale->planChange->approved_by ?? 0] ?? '',
            // Remise au-delà de la part de l'accueil : le gérant qui l'a accordée (pas le vendeur lui-même).
            'discountBy' => $sale->discount_approved_by !== null && $sale->discount_approved_by !== $sale->created_by ? ($names[$sale->discount_approved_by] ?? '') : '',
            'broughtBy' => $names[$sale->brought_by ?? 0] ?? '',
        ]);
    }

    private function sale(string $publicId): Sale
    {
        return Sale::query()->where('public_id', $publicId)->firstOrFail();
    }
}
