<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Data\RegistrationFee;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Inventory\Contracts\Stock;
use App\Modules\Inventory\Data\SellableProduct;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Sales\Actions\CancelSale;
use App\Modules\Sales\Actions\EmailQuote;
use App\Modules\Sales\Actions\EmailSaleReceipt;
use App\Modules\Sales\Actions\IssueQuote;
use App\Modules\Sales\Actions\OpenCashSession;
use App\Modules\Sales\Actions\PutOnTab;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Data\InvoiceCustomer;
use App\Modules\Sales\Data\InvoicePaper;
use App\Modules\Sales\Data\NewQuote;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\PlanChangeQuote;
use App\Modules\Sales\Data\Receipt;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleQuote;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Queries\AcceptedMethods;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\BranchCodes;
use App\Modules\Sales\Queries\CashDrawers;
use App\Modules\Sales\Queries\CashReport;
use App\Modules\Sales\Queries\CashRules;
use App\Modules\Sales\Queries\DeskCatalog;
use App\Modules\Sales\Queries\DiscountLimits;
use App\Modules\Sales\Queries\HeldPrices;
use App\Modules\Sales\Queries\Invoices;
use App\Modules\Sales\Queries\PlanChanges;
use App\Modules\Sales\Queries\QuoteRules;
use App\Modules\Sales\Queries\Quotes;
use App\Modules\Sales\Queries\ReceiptSettings;
use App\Modules\Sales\Queries\ReceiptSheet;
use App\Modules\Sales\Queries\SaleHistory;
use App\Modules\Sales\Queries\SaleReturns;
use App\Modules\Sales\Queries\TabRules;
use App\Modules\Sales\Queries\Tabs;
use App\Modules\Sales\Queries\TabStatement;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientStatuses;
use App\Support\Money\Money;
use App\Support\Offers\HolderStanding;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Caisse : le client (ou un client de passage), ses offres en tuiles (chacune à son meilleur prix
 * et avec la raison) et les produits de la salle (les plus vendus d'abord, code-barres à la
 * douchette), puis le ticket : début, quantités, remise accueil, code promo, paiement, « Encaisser ».
 * La vente se fait toujours dans la succursale choisie dans l'en-tête.
 */
#[Layout('layouts::admin')]
final class SaleDesk extends Component
{
    /** Les motifs de remise proposés d'un geste ; « Autre » les écrit. */
    private const array DISCOUNT_REASONS = ['loyal', 'goodwill', 'label'];

    #[Url(as: 'client')]
    public string $clientRef = '';

    /** Offre déjà choisie, par son code (« Renouveler » depuis un scan ou une relance). */
    #[Url(as: 'offre')]
    public string $offerCode = '';

    public ?int $personId = null;

    public string $clientSearch = '';

    /** Client de passage : une boisson ou un accessoire se vend sans fiche client. */
    public bool $walkIn = false;

    /**
     * Les produits du panier, dans l'ordre où ils ont été ajoutés : identifiant public → quantité.
     *
     * @var array<string, int>
     */
    public array $basket = [];

    /** Le rayon affiché : tout, les formules, ou une famille de produits. */
    public string $shelf = 'all';

    /**
     * Chaque ligne du ticket : l'offre, et son début. « follow » : l'abonnement commence à la suite
     * de ce que le client a déjà payé (le choix par défaut) ; sinon le jour choisi dans startsOn.
     * « change » : changement de formule, l'abonnement commence aujourd'hui et remplace celui en
     * cours, dont les jours payés restants sont déduits du prix.
     *
     * @var list<array{offer: string, startsOn: string, follow: bool, change: bool}>
     */
    public array $lines = [];

    /** La ligne du ticket que les tuiles remplissent. */
    public int $active = 0;

    /** L'offre (tuile) ouverte pour la ligne en cours : ses durées s'affichent. */
    public string $picked = '';

    /** Recherche ou code scanné (« CARNET-10 »). */
    public string $offerSearch = '';

    public string $scanMessage = '';

    /** Remise accueil, en pour cent du sous-total. */
    public string $discountPercent = '';

    public string $discountReason = '';

    /** Le motif choisi parmi les motifs courants, ou « other » pour l'écrire. */
    public string $discountReasonKey = '';

    /** Le panneau « Ajouter une remise » est ouvert. */
    public bool $discountOpen = false;

    /** Au-delà de ce que l'accueil accorde seule : le gérant choisi, son code de poste. */
    public string $discountApproverId = '';

    public string $discountPin = '';

    public string $discountApprovalError = '';

    /** Le gérant qui a accordé la remise, jusqu'à quel pourcentage, et quand (ISO, UTC). */
    public ?int $discountApprovedBy = null;

    public int $discountApprovedPercent = 0;

    public string $discountApprovedAt = '';

    /** « Amené par » : le coach qui a fait venir le client ('' : personne). */
    public string $broughtBy = '';

    /** Plusieurs moyens de paiement ou un paiement partiel. */
    public bool $splitPay = false;

    /** @var list<array{method: string, amount: string, reference: string}> */
    public array $payments = [];

    public string $note = '';

    /** Code promo appliqué à la vente (vide = aucun). */
    public string $promoCode = '';

    /** Ce que l'accueil tape avant « Appliquer ». */
    public string $codeInput = '';

    public string $codeMessage = '';

    public bool $codeOk = false;

    public string $error = '';

    /** Ouvrir la caisse depuis le ticket : un autre fond que celui laissé à la fermeture précédente. */
    public bool $drawerOther = false;

    public string $drawerFloat = '';

    /** L'accueil ne compte pas les frais d'inscription (client déjà inscrit dans l'ancien système). */
    public bool $skipFee = false;

    /** Offert en entier (direction) : vente à 0 F, avec un motif, sans paiement. */
    public bool $gift = false;

    /** La vente enregistrée : le ticket passe en « Encaissé ». */
    public string $sold = '';

    /** Le reçu envoyé à la demande par e-mail, à cette adresse. */
    public string $emailedTo = '';

    /** « Annuler la vente » est ouvert (vente encaissée, dans les 15 minutes). */
    public bool $cancelling = false;

    public string $cancelWhy = '';

    public string $cancelOther = '';

    public string $cancelError = '';

    /** Changement de formule à l'accueil : le gérant choisi pour le confirmer, et son code. */
    public string $approverId = '';

    public string $approvalPin = '';

    public string $approvalError = '';

    /** Qui a confirmé le changement de formule (code vérifié ici), et pour quoi : client, abonnement, offre. */
    #[Locked]
    public ?int $approvedBy = null;

    #[Locked]
    public string $approvedFor = '';

    /** « Transformer en vente » depuis la page d'un pro-forma : son identifiant public. */
    #[Url(as: 'proforma')]
    public string $quoteRef = '';

    /** Le pro-forma dont ce ticket est tiré : la vente lui sera liée. */
    #[Locked]
    public string $fromQuote = '';

    /** Le tiroir « Pro-forma » est ouvert : entreprise, IFU, adresse, e-mail, aperçu A4. */
    public bool $quoting = false;

    /** L'entreprise proposée choisie (-1 : une autre, à taper). */
    public int $quoteCompany = -1;

    public string $quoteName = '';

    public string $quoteTaxId = '';

    public string $quoteAddress = '';

    public string $quoteEmail = '';

    public string $quoteError = '';

    /** Le pro-forma qui vient d'être fait : le ticket passe en « Pro-forma prêt ». */
    #[Locked]
    public string $quoted = '';

    /** Le pro-forma renvoyé par e-mail à la demande, à cette adresse. */
    public string $quoteSentTo = '';

    public function mount(Clients $clients, Offers $offers, BranchContext $context, BranchClock $clock): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        if ($this->clientRef !== '') {
            $this->personId = $clients->find($this->clientRef)?->id;
        }
        $offer = '';
        $branchId = $context->id();
        if ($this->offerCode !== '' && $branchId !== null) {
            $found = $offers->findByCode($this->offerCode, $branchId)->publicId ?? '';
            // Une offre réservée à une convention ne se propose qu'à ses membres.
            $quote = $this->quotes($offers, $branchId)[$found] ?? null;
            if ($quote !== null) {
                $offer = $found;
                $this->picked = $quote->offer->offerPublicId;
            }
        }
        $this->lines = [self::line($offer, $clock->today($branchId))];
        $this->payments = [['method' => app(AcceptedMethods::class)->first($branchId)->value, 'amount' => '', 'reference' => '']];
        if ($this->quoteRef !== '' && $branchId !== null) {
            $this->restoreQuote($this->quoteRef, $clients, $clock->today($branchId));
        }
    }

    public function pickClient(string $publicId, Clients $clients, Offers $offers, BranchContext $context): void
    {
        $client = $clients->find($publicId);
        $this->personId = $client?->id;
        $this->clientRef = $client !== null ? $client->code : '';
        $this->clientSearch = '';
        $this->walkIn = false;
        $this->skipFee = false;
        $this->dropUnavailable($offers, $context);
        $this->dropChange();
    }

    public function clearClient(Offers $offers, BranchContext $context): void
    {
        $this->personId = null;
        $this->walkIn = false;
        $this->clientRef = '';
        $this->skipFee = false;
        $this->dropUnavailable($offers, $context);
        $this->dropChange();
    }

    /**
     * « Client de passage » : des produits sans fiche client. Une formule déjà dans le ticket y
     * reste, signalée : elle demande la fiche du client.
     */
    public function passBy(Offers $offers, BranchContext $context): void
    {
        $this->personId = null;
        $this->clientRef = '';
        $this->clientSearch = '';
        $this->walkIn = true;
        $this->skipFee = false;
        $this->gift = false;
        $this->dropUnavailable($offers, $context);
        $this->dropChange();
        if ($this->shelf === 'offers') {
            $this->shelf = 'all';
        }
    }

    /** Un rayon : tout, les formules, ou une famille de produits. */
    public function pickShelf(string $shelf): void
    {
        $this->shelf = in_array($shelf, ['all', 'offers', 'drink', 'supplement', 'accessory', 'other'], true) ? $shelf : 'all';
    }

    /** Une tuile de produit, ou un code-barres : une unité de plus dans le panier. */
    public function addProduct(string $publicId, BranchContext $context, Stock $stock): void
    {
        $branchId = $context->id();
        if ($branchId === null || $stock->priced([$publicId], $branchId, app()->getLocale()) === []) {
            return;
        }
        if ($this->gift) {
            $this->scanMessage = __('sales::sales.errors.gift_offers_only');

            return;
        }
        $this->basket[$publicId] = min(RecordSale::MAX_QUANTITY, ($this->basket[$publicId] ?? 0) + 1);
        $this->scanMessage = '';
    }

    public function lessProduct(string $publicId): void
    {
        if (! isset($this->basket[$publicId])) {
            return;
        }
        if ($this->basket[$publicId] <= 1) {
            unset($this->basket[$publicId]);

            return;
        }
        $this->basket[$publicId]--;
    }

    public function removeProduct(string $publicId): void
    {
        unset($this->basket[$publicId]);
    }

    /** Les frais d'inscription baissent le prix : comme une remise, seulement pour qui peut en faire. */
    public function toggleFee(): void
    {
        abort_unless(Gate::allows('sales.discount'), 403);
        $this->skipFee = ! $this->skipFee;
    }

    /**
     * « Offrir » : la direction donne la formule en entier, vente à 0 F (remplace l'ancien droit
     * ajouté sans vente). Le motif est demandé ; la vente reste dans les ventes.
     */
    public function toggleGift(): void
    {
        abort_unless(Gate::allows('sales.give'), 403);
        if (! $this->gift && $this->basket !== []) {
            $this->error = __('sales::sales.errors.gift_offers_only');

            return;
        }
        $this->gift = ! $this->gift;
        $this->discountPercent = '';
        $this->error = '';
        if ($this->gift) {
            $this->dropChange();
        }
    }

    /** Une tuile : ses durées s'ouvrent ; une offre à durée unique va directement au ticket. */
    public function pickOffer(string $offerPublicId, Offers $offers, BranchContext $context): void
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return;
        }
        $tile = $this->tile($offerPublicId, $offers, $branchId);
        if ($tile === null || $tile['off'] || $this->walkIn) {
            return;
        }
        $this->picked = $offerPublicId;
        $this->scanMessage = '';
        $current = $this->lines[$this->active]['offer'] ?? '';
        $mine = array_column($tile['durations'], 'publicId');
        if (count($mine) === 1) {
            $this->setLineOffer($mine[0]);
        } elseif (! in_array($current, $mine, true)) {
            $this->setLineOffer('');
        }
    }

    public function pickDuration(string $publicId, Offers $offers, BranchContext $context): void
    {
        $branchId = $context->id();
        if ($branchId !== null && isset($this->quotes($offers, $branchId)[$publicId])) {
            $this->setLineOffer($publicId);
        }
    }

    /**
     * Entrée dans la recherche : un code d'offre ou un code-barres de produit, scanné ou tapé,
     * va directement au ticket.
     */
    public function scan(Offers $offers, BranchContext $context, Stock $stock): void
    {
        $branchId = $context->id();
        $code = trim($this->offerSearch);
        if ($branchId === null || $code === '') {
            return;
        }
        $product = $stock->find($code, $branchId, app()->getLocale());
        if ($product !== null) {
            $this->addProduct($product->publicId, $context, $stock);
            if ($this->scanMessage === '') {
                $this->offerSearch = '';
            }

            return;
        }
        $found = $offers->findByCode($code, $branchId);
        $quote = $found !== null ? ($this->quotes($offers, $branchId)[$found->publicId] ?? null) : null;
        if ($quote === null) {
            $this->scanMessage = __($stock->sellable($branchId, app()->getLocale()) !== [] ? 'sales::sales.desk.scan_unknown_any' : 'sales::sales.desk.scan_unknown', ['code' => mb_strtoupper($code)]);

            return;
        }
        if ($this->walkIn) {
            $this->scanMessage = __('sales::sales.errors.offer_needs_client');

            return;
        }
        // Une offre fermée à ce client (découverte déjà faite) ne passe pas non plus par le scan.
        $tile = $this->tile($quote->offer->offerPublicId, $offers, $branchId);
        if ($tile !== null && $tile['off']) {
            $this->scanMessage = $quote->offer->name.' : '.($tile['badge']['text'] ?? '');

            return;
        }
        $this->picked = $quote->offer->offerPublicId;
        $this->setLineOffer($quote->offer->publicId);
        $this->offerSearch = '';
        $this->scanMessage = '';
    }

    public function editLine(int $index, Offers $offers, BranchContext $context): void
    {
        if (! isset($this->lines[$index])) {
            return;
        }
        $this->active = $index;
        $branchId = $context->id();
        $quote = $branchId !== null ? ($this->quotes($offers, $branchId)[$this->lines[$index]['offer']] ?? null) : null;
        $this->picked = $quote !== null ? $quote->offer->offerPublicId : '';
    }

    /** Un jour choisi (« Autre date », une date proposée) : la ligne ne suit plus l'abonnement en cours. */
    public function startOn(int $index, string $day): void
    {
        if (isset($this->lines[$index]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1) {
            $this->lines[$index]['startsOn'] = $day;
            $this->lines[$index]['follow'] = false;
            $this->lines[$index]['change'] = false;
        }
    }

    /** « Aujourd'hui » : la ligne commence le jour de la succursale, même si des jours se perdent. */
    public function startToday(int $index, BranchContext $context, BranchClock $clock): void
    {
        $this->startOn($index, $clock->today($context->id()));
    }

    /** « À la suite » : la ligne commence le lendemain de ce que le client a déjà payé. */
    public function startAfter(int $index): void
    {
        if (isset($this->lines[$index])) {
            $this->lines[$index]['follow'] = true;
            $this->lines[$index]['change'] = false;
        }
    }

    /**
     * « Changer de formule » : la ligne commence aujourd'hui et remplace l'abonnement en cours ; ses
     * jours payés restants sont déduits. Une seule ligne par vente, jamais avec une formule offerte.
     */
    public function startChange(int $index, Offers $offers, BranchContext $context, BranchClock $clock, PlanChanges $changes): void
    {
        $branchId = $context->id();
        if ($branchId === null || ! isset($this->lines[$index]) || $this->gift) {
            return;
        }
        $change = $this->changeFor($index, $this->quotes($offers, $branchId), $branchId, $changes);
        if ($change === null || ! $change->allowed()) {
            return;
        }
        $today = $clock->today($branchId);
        $lines = [];
        foreach ($this->lines as $i => $line) {
            $lines[] = $i === $index ? [...$line, 'startsOn' => $today, 'follow' => false, 'change' => true] : [...$line, 'change' => false];
        }
        $this->lines = $lines;
    }

    /** Le gérant confirme le changement de formule à l'accueil, avec son code de poste. */
    public function approveChange(Offers $offers, BranchContext $context, PlanChanges $changes, StaffApprovals $approvals): void
    {
        $this->approvalError = '';
        $branchId = $context->id();
        $index = $this->changeIndex();
        if ($branchId === null || $index === null || $this->personId === null) {
            return;
        }
        $change = $this->changeFor($index, $this->quotes($offers, $branchId), $branchId, $changes);
        $approverId = (int) $this->approverId;
        if ($change === null || ! array_key_exists($approverId, $approvals->approvers($branchId, 'sales.change_plan'))) {
            $this->approvalError = __('sales::sales.desk.change.pick_manager');

            return;
        }
        try {
            $approvals->approve($approverId, $this->approvalPin, $branchId, 'sales.change_plan');
        } catch (StationRefused $e) {
            $this->approvalError = $e->getMessage();
            $this->approvalPin = '';

            return;
        }
        $this->approvedBy = $approverId;
        $this->approvedFor = $this->approvalKey($change, $index);
        $this->approvalPin = '';
        if ($this->error === __('sales::sales.errors.change_needs_manager')) {
            $this->error = '';
        }
    }

    public function clearApproval(): void
    {
        $this->reset('approvedBy', 'approvedFor', 'approvalPin', 'approvalError');
    }

    public function toggleDiscount(): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->discountOpen = ! $this->discountOpen;
    }

    /** Un pourcentage proposé (0 : pas de remise). Au-delà du plafond, la vente est refusée. */
    public function pickDiscount(int $percent): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        abort_if($this->gift || $percent < 0 || $percent > 100, 404);
        $this->discountPercent = $percent > 0 ? (string) $percent : '';
        if ($percent === 0) {
            $this->reset('discountReason', 'discountReasonKey');
        }
        $this->error = '';
    }

    /** Un motif courant, ou « Autre » pour l'écrire. */
    public function pickReason(string $key): void
    {
        abort_unless(in_array($key, [...self::DISCOUNT_REASONS, 'other'], true), 404);
        $this->discountReasonKey = $key;
        $this->discountReason = $key === 'other' ? '' : __('sales::sales.desk.disc.reasons.'.$key);
    }

    /** Le gérant accorde la remise à l'accueil avec son code de poste, jusqu'au pourcentage affiché. */
    public function approveDiscount(StaffApprovals $approvals, BranchContext $context, DiscountLimits $limits): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->discountApprovalError = '';
        $branchId = $context->id();
        $percent = (int) preg_replace('/\D/', '', $this->discountPercent);
        if ($branchId === null || $percent === 0) {
            return;
        }
        $approverId = (int) $this->discountApproverId;
        if (! array_key_exists($approverId, $approvals->approvers($branchId, 'sales.discount'))) {
            $this->discountApprovalError = __('sales::sales.desk.change.pick_manager');

            return;
        }
        try {
            $approvals->approve($approverId, $this->discountPin, $branchId, 'sales.discount');
        } catch (StationRefused $e) {
            $this->discountApprovalError = $e->getMessage();
            $this->discountPin = '';

            return;
        }
        $this->discountApprovedBy = $approverId;
        $this->discountApprovedPercent = $percent;
        $this->discountApprovedAt = now()->toIso8601String();
        $this->discountPin = '';
        if ($this->error === __('sales::sales.errors.discount_needs_manager', ['free' => $limits->free($branchId)])) {
            $this->error = '';
        }
    }

    public function clearDiscountApproval(): void
    {
        $this->reset('discountApprovedBy', 'discountApprovedPercent', 'discountApprovedAt', 'discountPin', 'discountApprovalError');
    }

    /** « Amené par » : un coach de la salle, ou personne. */
    public function pickCoach(string $staffId): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->broughtBy = $this->broughtBy === $staffId ? '' : $staffId;
    }

    /** Le calendrier « Autre date » écrit directement dans la ligne. */
    public function updatedLines(mixed $value, string $key): void
    {
        if (preg_match('/^(\d+)\.startsOn$/', $key, $m) === 1 && isset($this->lines[(int) $m[1]])) {
            $this->lines[(int) $m[1]]['follow'] = false;
            $this->lines[(int) $m[1]]['change'] = false;
        }
    }

    /** Le client donne un code promo : il vaut si la promotion est en cours ici, au comptoir. */
    public function applyCode(Offers $offers, BranchContext $context): void
    {
        $code = mb_strtoupper(trim($this->codeInput));
        $branchId = $context->id();
        if ($code === '' || $branchId === null) {
            $this->clearCode();

            return;
        }
        $label = $offers->promoCode($code, $branchId, false, app()->getLocale());
        $this->codeOk = $label !== null;
        $this->promoCode = $label !== null ? $code : '';
        $this->codeInput = $code;
        $this->codeMessage = $label !== null
            ? __('sales::sales.desk.code_ok', ['label' => $label])
            : __('sales::sales.desk.code_unknown', ['code' => $code]);
    }

    public function clearCode(): void
    {
        $this->reset('promoCode', 'codeInput', 'codeMessage', 'codeOk');
    }

    public function addLine(BranchContext $context, BranchClock $clock): void
    {
        $this->lines[] = self::line('', $clock->today($context->id()));
        $this->active = count($this->lines) - 1;
        $this->picked = '';
    }

    public function removeLine(int $index, BranchContext $context, BranchClock $clock): void
    {
        $this->lines = array_values(array_filter($this->lines, fn (int $k): bool => $k !== $index, ARRAY_FILTER_USE_KEY));
        if ($this->lines === []) {
            $this->lines = [self::line('', $clock->today($context->id()))];
        }
        $this->active = min($this->active, count($this->lines) - 1);
        $this->picked = '';
    }

    public function pickMethod(string $method, AcceptedMethods $methods, BranchContext $context): void
    {
        if (PaymentMethod::tryFrom($method) !== null && in_array(PaymentMethod::from($method), $methods->forBranch($context->id()), true)) {
            $this->payments[0]['method'] = $method;
        }
    }

    public function toggleSplit(): void
    {
        $this->splitPay = ! $this->splitPay;
        if (! $this->splitPay) {
            $this->payments = [[...$this->payments[0], 'amount' => '']];
        }
    }

    public function addPayment(AcceptedMethods $methods, BranchContext $context): void
    {
        $this->payments[] = ['method' => $methods->second($context->id())->value, 'amount' => '', 'reference' => ''];
    }

    public function removePayment(int $index): void
    {
        $this->payments = array_values(array_filter($this->payments, fn (int $k): bool => $k !== $index, ARRAY_FILTER_USE_KEY));
    }

    /** Met dans cette ligne d'encaissement tout ce qui reste à payer. */
    public function fillRest(int $index, Offers $offers, BranchContext $context, Settings $settings): void
    {
        $totals = $this->totals($offers, $context, $settings);
        if ($totals === null || ! isset($this->payments[$index])) {
            return;
        }
        $this->payments[$index]['amount'] = '';
        $others = $this->paidMinor($totals['currency']);
        $rest = max(0, $totals['total']->amountMinor - $others);
        $this->payments[$index]['amount'] = Money::of($rest, $totals['currency'])->toDecimalString();
    }

    /**
     * Ouvrir la caisse sans quitter le ticket (première vente en espèces) : avec le fond laissé à la
     * fermeture précédente, ou un autre montant (signalé au gérant).
     */
    public function openDrawer(OpenCashSession $open, CashDrawers $drawers, CashRules $rules, BranchContext $context): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->error = '';
        $branchId = $context->id();
        $me = auth()->id();
        if ($branchId === null || ! is_int($me)) {
            return;
        }
        $station = $drawers->station();
        $proposed = $drawers->lastClosing($branchId, $station, $me)?->left_minor;
        $float = $proposed;
        if ($this->drawerOther || $proposed === null) {
            $text = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim($this->drawerFloat));
            try {
                $float = preg_match('/^\d+([.,]\d{1,2})?$/', $text) === 1 ? Money::fromDecimal(str_replace(',', '.', $text), $rules->currency())->amountMinor : null;
            } catch (InvalidArgumentException) {
                $float = null;
            }
        }
        if ($float === null) {
            $this->error = __('sales::sales.errors.drawer_float_invalid');

            return;
        }
        try {
            $open->handle($branchId, $station, $me, $float);
            $this->reset('drawerOther', 'drawerFloat');
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
        }
    }

    public function drawerDifferent(): void
    {
        $this->drawerOther = ! $this->drawerOther;
    }

    public function pickDrawerFloat(int $minor, CashRules $rules): void
    {
        $this->drawerFloat = Money::of($minor, $rules->currency())->toDecimalString();
    }

    public function save(RecordSale $record, Offers $offers, BranchContext $context, Settings $settings, CashDrawers $drawers): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        // La remise est à tous les vendeurs (au-delà de leur part, le gérant tape son code) ; les frais, non.
        abort_if($this->skipFee && ! Gate::allows('sales.discount'), 403);
        abort_if($this->gift && ! Gate::allows('sales.give'), 403);
        $this->error = '';
        $branchId = $context->id();
        if ($branchId === null || $this->sold !== '' || $this->quoted !== '') {
            return;
        }
        $personId = $this->personId;
        if ($personId === null && ! $this->walkIn) {
            $this->error = __('sales::sales.errors.client_or_walk_in');

            return;
        }
        $totals = $this->totals($offers, $context, $settings);
        if ($totals === null) {
            return;
        }

        $today = app(BranchClock::class)->today($branchId);
        $quotes = $this->quotes($offers, $branchId);
        $plan = $this->plan($quotes, $this->standing($today), $today, $branchId);
        // À l'accueil, un changement de formule attend la confirmation du gérant, pour ce client et cette formule.
        $changeIndex = $this->changeIndex();
        $approvedBy = null;
        if ($changeIndex !== null && ! Gate::allows('sales.change_plan')) {
            $change = $this->changeFor($changeIndex, $quotes, $branchId, app(PlanChanges::class));
            if ($change === null || $this->approvedBy === null || $this->approvedFor !== $this->approvalKey($change, $changeIndex)) {
                $this->error = __('sales::sales.errors.change_needs_manager');

                return;
            }
            $approvedBy = $this->approvedBy;
        }
        foreach ($plan as $i => $row) {
            if ($this->lines[$i]['offer'] !== '' && $row['start'] < $today) {
                $this->error = __('sales::sales.errors.start_in_past');

                return;
            }
        }

        try {
            $lines = [];
            foreach ($this->lines as $i => $line) {
                if ($line['offer'] === '') {
                    continue;
                }
                $lines[] = new SaleLineInput($line['offer'], CarbonImmutable::parse($plan[$i]['start']), $line['change']);
            }
            $currency = $totals['currency'];
            $payments = [];
            foreach ($this->gift ? [] : $this->payments as $i => $payment) {
                $amount = trim($payment['amount']);
                // Un seul moyen de paiement : sans montant saisi, il couvre tout le ticket.
                if ($amount === '' && ! $this->splitPay && $i === 0) {
                    $payments[] = new PaymentInput(PaymentMethod::from($payment['method']), $totals['total']->amountMinor, $payment['reference']);

                    continue;
                }
                if ($amount === '' || (! $this->splitPay && $i > 0)) {
                    continue;
                }
                $payments[] = new PaymentInput(
                    PaymentMethod::from($payment['method']),
                    Money::fromDecimal($amount, $currency)->amountMinor,
                    $payment['reference'],
                );
            }
            $products = [];
            foreach ($this->basket as $publicId => $quantity) {
                $products[] = new SaleProductInput((string) $publicId, $quantity);
            }
            $id = auth()->id();
            // Des espèces entrent : la caisse d'ici doit être ouverte (le ticket propose de l'ouvrir).
            $cash = array_filter($payments, fn (PaymentInput $p): bool => $p->method === PaymentMethod::Cash && $p->amountMinor > 0);
            if ($cash !== [] && (! is_int($id) || $drawers->here($branchId, $id) === null)) {
                $this->error = __('sales::sales.errors.drawer_closed_desk');

                return;
            }
            $sale = $record->handle(new NewSale(
                $personId,
                $branchId,
                $lines,
                $payments,
                $totals['discount']->amountMinor,
                $this->discountReason,
                $this->note,
                $this->promoCode !== '' ? $this->promoCode : null,
                $this->skipFee && $totals['fee'] !== null,
                $this->gift,
                $approvedBy,
                $products,
                $this->discountApprovedBy !== null && $totals['percent'] <= $this->discountApprovedPercent ? $this->discountApprovedBy : null,
                $this->broughtBy !== '' ? (int) $this->broughtBy : null,
                quoteId: $this->fromQuote !== '' ? SaleQuote::query()->where('public_id', $this->fromQuote)->value('id') : null,
            ), is_int($id) ? $id : null);
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();

            return;
        } catch (InvalidArgumentException) {
            $this->error = __('sales::sales.errors.amount_unreadable');

            return;
        }

        $this->sold = $sale->public_id;
    }

    /**
     * « Produits sur l'ardoise » : le client connu prend ses produits maintenant et paiera plus
     * tard. Rien n'est encaissé ; au-delà du plafond de la salle, c'est refusé et le gérant le sait.
     */
    public function putOnTab(PutOnTab $put, Offers $offers, BranchContext $context, Settings $settings): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->error = '';
        $branchId = $context->id();
        if ($branchId === null || $this->sold !== '' || $this->personId === null) {
            return;
        }
        $totals = $this->totals($offers, $context, $settings);
        if ($totals === null) {
            return;
        }
        $products = [];
        foreach ($this->basket as $publicId => $quantity) {
            $products[] = new SaleProductInput((string) $publicId, $quantity);
        }
        // Les formules ne vont jamais sur l'ardoise : le bouton n'apparaît qu'avec des produits seuls.
        if (collect($this->lines)->contains(fn (array $line): bool => $line['offer'] !== '')) {
            $this->error = __('sales::sales.errors.tab_products_only');

            return;
        }
        try {
            $id = auth()->id();
            $sale = $put->handle(new NewSale(
                personId: $this->personId,
                branchId: $branchId,
                lines: [],
                payments: [],
                discountMinor: $totals['discount']->amountMinor,
                discountReason: $this->discountReason,
                note: $this->note,
                gift: $this->gift,
                products: $products,
                discountApprovedBy: $this->discountApprovedBy !== null && $totals['percent'] <= $this->discountApprovedPercent ? $this->discountApprovedBy : null,
                broughtBy: $this->broughtBy !== '' ? (int) $this->broughtBy : null,
            ), is_int($id) ? $id : null);
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->sold = $sale->public_id;
    }

    /** Ticket suivant : on garde la succursale, on repart de zéro. */
    public function newSale(BranchContext $context, BranchClock $clock): void
    {
        $this->reset('clientRef', 'offerCode', 'personId', 'clientSearch', 'walkIn', 'basket', 'shelf', 'picked', 'offerSearch', 'scanMessage', 'discountPercent', 'discountReason', 'splitPay', 'note', 'promoCode', 'codeInput', 'codeMessage', 'codeOk', 'error', 'sold', 'active', 'skipFee', 'gift', 'approverId', 'approvalPin', 'approvalError', 'approvedBy', 'approvedFor', 'emailedTo', 'discountReasonKey', 'discountOpen', 'discountApproverId', 'discountPin', 'discountApprovalError', 'discountApprovedBy', 'discountApprovedPercent', 'discountApprovedAt', 'broughtBy', 'cancelling', 'cancelWhy', 'cancelOther', 'cancelError', 'quoteRef', 'fromQuote', 'quoting', 'quoteCompany', 'quoteName', 'quoteTaxId', 'quoteAddress', 'quoteEmail', 'quoteError', 'quoted', 'quoteSentTo');
        $this->lines = [self::line('', $clock->today($context->id()))];
        $this->payments = [['method' => app(AcceptedMethods::class)->first($context->id())->value, 'amount' => '', 'reference' => '']];
    }

    /**
     * « Pro-forma » : le ticket tel qu'il serait encaissé, au nom d'une entreprise (proposée si on
     * l'a déjà facturée pour ce client, ou sa convention). Rien n'est encaissé.
     */
    public function openQuote(Invoices $invoices): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->error = '';
        if ($this->sold !== '' || $this->quoted !== '') {
            return;
        }
        if ($this->personId === null && ! $this->walkIn) {
            $this->error = __('sales::sales.errors.client_or_walk_in');

            return;
        }
        $this->reset('quoteName', 'quoteTaxId', 'quoteAddress', 'quoteEmail', 'quoteError');
        $this->quoting = true;
        $this->pickQuoteCompany($this->quoteSuggestions($invoices) !== [] ? 0 : -1, $invoices);
    }

    public function closeQuote(): void
    {
        $this->reset('quoting', 'quoteError');
    }

    /** Une entreprise proposée : ses champs sont repris, modifiables ; -1 : une autre, à taper. */
    public function pickQuoteCompany(int $index, Invoices $invoices): void
    {
        $this->quoteError = '';
        $picked = $this->quoteSuggestions($invoices)[$index] ?? null;
        $this->quoteCompany = $picked !== null ? $index : -1;
        if ($picked === null) {
            $this->reset('quoteName', 'quoteTaxId', 'quoteAddress', 'quoteEmail');

            return;
        }
        ['name' => $this->quoteName, 'taxId' => $this->quoteTaxId, 'address' => $this->quoteAddress, 'email' => $this->quoteEmail] = $picked['customer']->toArray();
    }

    /** Fait le pro-forma (et l'envoie si un e-mail est donné) ; le ticket reste tel quel. */
    public function issueQuote(IssueQuote $issue, Offers $offers, BranchContext $context, Settings $settings): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        abort_if($this->skipFee && ! Gate::allows('sales.discount'), 403);
        $this->quoteError = '';
        $branchId = $context->id();
        if ($branchId === null || $this->sold !== '' || $this->quoted !== '') {
            return;
        }
        $input = $this->quoteInput($offers, $context, $settings);
        if ($input === null) {
            return;
        }
        try {
            $id = auth()->id();
            $quote = $issue->handle($input, $this->quoteCustomer(), is_int($id) ? $id : null);
        } catch (SaleRefused $e) {
            $this->quoteError = $e->getMessage();

            return;
        }
        $this->quoted = $quote->public_id;
        $this->quoting = false;
        $this->quoteSentTo = $quote->customer_email ?? '';
    }

    /** Renvoie le pro-forma qui vient d'être fait à l'e-mail de l'entreprise. */
    public function emailQuote(EmailQuote $email): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $quote = $this->quoted !== '' ? SaleQuote::query()->where('public_id', $this->quoted)->first() : null;
        $this->quoteSentTo = $quote !== null ? ($email->handle($quote) ?? '') : '';
    }

    /** « Transformer en vente » : le panier est déjà là, il ne reste qu'à encaisser. */
    public function convertQuote(): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        if ($this->quoted === '') {
            return;
        }
        $this->fromQuote = $this->quoted;
        $this->reset('quoted', 'quoteSentTo', 'error');
    }

    /** Ce ticket n'est plus la vente du pro-forma (l'accueil s'est trompé de pro-forma). */
    public function forgetQuote(): void
    {
        $this->reset('fromQuote', 'quoteRef');
    }

    public function render(Clients $clients, Offers $offers, BranchContext $context, Settings $settings, DeskCatalog $catalog, BranchClock $clock, BranchCodes $codes, PlanChanges $changes, StaffApprovals $approvals): View
    {
        $branchId = $context->id();
        $locale = app()->getLocale();
        $term = trim($this->clientSearch);
        $quotes = $branchId !== null ? $this->quotes($offers, $branchId) : [];
        $client = $this->personId !== null ? $clients->findById($this->personId) : null;
        $today = $clock->today($branchId);
        $standing = $this->standing($today);
        $tiles = $catalog->tiles(array_values($quotes), $standing, $this->offerSearch, $locale);
        $sellable = $branchId !== null ? app(Stock::class)->sellable($branchId, $locale) : [];
        $byId = [];
        foreach ($sellable as $product) {
            $byId[$product->publicId] = $product;
        }
        $status = $this->personId !== null && app()->bound(ClientStatuses::class)
            ? (app(ClientStatuses::class)->for([$this->personId], $branchId)[$this->personId] ?? null)
            : null;
        $sale = $this->sold !== '' ? Sale::query()->where('public_id', $this->sold)->first() : null;
        $sale?->load(['planChange', 'payments', 'refunds']);
        // Changer de formule : ce que vaudrait l'avoir pour la ligne ouverte, et pourquoi ce n'est pas possible.
        $change = $branchId !== null && $sale === null ? $this->changeFor($this->active, $quotes, $branchId, $changes) : null;
        $changeIndex = $this->changeIndex();
        $changeRefusal = match (true) {
            $change === null => null,
            $this->gift => 'not_with_gift',
            $changeIndex !== null && $changeIndex !== $this->active => 'one_line',
            default => $change->refusal,
        };
        $canChange = Gate::allows('sales.change_plan');
        $needsApproval = $change !== null && $changeIndex === $this->active && ! $canChange;
        $approved = $needsApproval && $this->approvedBy !== null && $this->approvedFor === $this->approvalKey($change, $this->active);

        return view('sales::livewire.desk', [
            'branchId' => $branchId,
            'client' => $client,
            'status' => $status,
            'isNew' => $standing !== null && $standing->isNew,
            // Les notes « à savoir » du client (« reste 5 000 F à régler ») se lisent avant d'encaisser.
            'toKnow' => $this->personId !== null ? $clients->toKnow($this->personId) : [],
            // Une carte étudiant expirée se voit avant de vendre un tarif étudiant.
            'warnings' => $this->personId !== null ? $clients->documentWarnings($this->personId) : [],
            'matches' => $this->personId === null && mb_strlen($term) >= 2 ? $clients->search($term, 6) : [],
            'hasOffers' => $quotes !== [],
            'tiles' => $tiles,
            'pickedTile' => collect($tiles)->firstWhere('offer', $this->picked),
            'ticket' => $this->ticket($quotes, $standing, $today, $branchId, $locale),
            'basketRows' => $this->basketRows($byId, $locale),
            'productTiles' => $this->productTiles($sellable, $locale),
            'shelves' => $this->shelves($tiles, $sellable),
            'standing' => $standing,
            'today' => $today,
            'clientUrl' => $client !== null ? route('clients.show', $client->publicId) : null,
            'methods' => app(AcceptedMethods::class)->forBranch($branchId),
            'totals' => $this->totals($offers, $context, $settings, $quotes, $byId),
            'canDiscount' => Gate::allows('sales.discount'),
            'canGive' => Gate::allows('sales.give'),
            'sale' => $sale,
            'saleRef' => $sale !== null ? $sale->reference($codes->code($sale->branch_id)) : '',
            'locale' => $locale,
            'change' => $change,
            'changeRefusal' => $changeRefusal,
            'needsApproval' => $needsApproval,
            'approvers' => $needsApproval && ! $approved ? $approvals->approvers($branchId, 'sales.change_plan') : [],
            'approvedName' => $approved ? $this->staffName($this->approvedBy) : '',
            'soldApprover' => $sale?->planChange?->approved_by !== null ? $this->staffName($sale->planChange->approved_by) : '',
            ...$this->discountPanel($branchId, $approvals, $clock),
            'coaches' => $branchId !== null && $sale === null ? $this->coaches($branchId) : [],
            ...$this->receiptActions($sale, $locale),
            ...$this->cancelPanel($sale, $clock, $locale),
            ...$this->tabPanel($branchId, $sale, $locale),
            ...$this->drawerPanel($branchId, $sale, $locale),
            ...$this->quotePanel($branchId, $offers, $context, $settings, $locale),
        ]);
    }

    /**
     * Le pro-forma : le tiroir (entreprises proposées, aperçu A4), le pro-forma qui vient d'être fait,
     * ou celui dont le ticket est tiré (et ce qui a changé depuis : prix, validité).
     *
     * @return array{quoteDrawer: array{suggestions: list<array{customer: InvoiceCustomer, from: string}>, paper: InvoicePaper|null, refusal: string}|null, quotedDoc: ?array{reference: string, total: string, client: string, until: string, email: ?string, url: string, printUrl: string}, sourceQuote: ?array{reference: string, total: string, url: string, expired: bool, until: string, now: string, differs: bool}}
     */
    private function quotePanel(?int $branchId, Offers $offers, BranchContext $context, Settings $settings, string $locale): array
    {
        $quotes = app(Quotes::class);
        $drawer = null;
        if ($this->quoting && $branchId !== null) {
            $paper = null;
            $refusal = '';
            $input = $this->quoteInput($offers, $context, $settings, false);
            try {
                $paper = $input !== null ? $quotes->preview(app(IssueQuote::class)->draft($input, is_int(auth()->id()) ? auth()->id() : null), $this->quoteCustomer(), $branchId) : null;
            } catch (SaleRefused $e) {
                $refusal = $e->getMessage();
            }
            $drawer = ['suggestions' => $this->quoteSuggestions(app(Invoices::class)), 'paper' => $paper, 'refusal' => $refusal, 'days' => app(QuoteRules::class)->days($branchId), 'held' => app(QuoteRules::class)->holdsPrices($branchId)];
        }
        $made = $this->quoted !== '' ? SaleQuote::query()->where('public_id', $this->quoted)->first() : null;
        $source = $this->fromQuote !== '' && $this->sold === '' ? SaleQuote::query()->where('public_id', $this->fromQuote)->first() : null;
        $now = $source !== null ? $this->totals($offers, $context, $settings) : null;

        return [
            'quoteDrawer' => $drawer,
            'quotedDoc' => $made !== null ? [
                'reference' => $quotes->reference($made),
                'total' => $made->total()->format($locale),
                'client' => $made->customer_name,
                'until' => $quotes->validUntil($made, $locale),
                'email' => $made->customer_email,
                'url' => route('sales.quote', $made->public_id),
                'printUrl' => route('sales.quote', ['quote' => $made->public_id, 'imprimer' => 1]),
            ] : null,
            'sourceQuote' => $source !== null ? [
                'reference' => $quotes->reference($source),
                'total' => $source->total()->format($locale),
                'url' => route('sales.quote', $source->public_id),
                'expired' => $quotes->expired($source),
                'until' => $quotes->validUntil($source, $locale),
                'now' => $now !== null ? $now['total']->format($locale) : '',
                'differs' => $now !== null && $now['total']->amountMinor !== $source->total_minor,
                'held' => $this->heldPrices() !== null,
            ] : null,
        ];
    }

    /**
     * Les entreprises à proposer : celles déjà facturées pour ce client, sa convention, puis le
     * client lui-même (un particulier qui veut un pro-forma à son nom).
     *
     * @return list<array{customer: InvoiceCustomer, from: string}>
     */
    private function quoteSuggestions(Invoices $invoices): array
    {
        $out = $invoices->suggestionsFor($this->personId);
        $client = $this->personId !== null ? app(Clients::class)->findById($this->personId) : null;
        if ($client !== null && ! collect($out)->contains(fn (array $s): bool => mb_strtolower($s['customer']->name) === mb_strtolower($client->name))) {
            $out[] = ['customer' => new InvoiceCustomer($client->name, null, null, $client->email), 'from' => 'client'];
        }

        return $out;
    }

    private function quoteCustomer(): InvoiceCustomer
    {
        return new InvoiceCustomer($this->quoteName, $this->quoteTaxId, $this->quoteAddress, $this->quoteEmail);
    }

    /**
     * Le ticket pour un pro-forma : offres (avec leur début), produits, remise, code promo, frais,
     * coach. Null (avec la raison dans le ticket) s'il manque le client ou si rien n'est choisi.
     */
    private function quoteInput(Offers $offers, BranchContext $context, Settings $settings, bool $say = true): ?NewQuote
    {
        $branchId = $context->id();
        $totals = $branchId !== null ? $this->totals($offers, $context, $settings) : null;
        if ($branchId === null || $totals === null || ($this->personId === null && ! $this->walkIn)) {
            return null;
        }
        $today = app(BranchClock::class)->today($branchId);
        $plan = $this->plan($this->quotes($offers, $branchId), $this->standing($today), $today, $branchId);
        $lines = [];
        $follow = [];
        foreach ($this->lines as $i => $line) {
            if ($line['offer'] === '') {
                continue;
            }
            $lines[] = new SaleLineInput($line['offer'], CarbonImmutable::parse($plan[$i]['start']), $line['change']);
            $follow[] = $line['follow'];
        }
        $products = [];
        foreach ($this->basket as $publicId => $quantity) {
            $products[] = new SaleProductInput((string) $publicId, $quantity);
        }
        if ($lines === [] && $products === []) {
            if ($say) {
                $this->quoteError = __('sales::sales.errors.no_lines');
            }

            return null;
        }

        return new NewQuote(new NewSale(
            personId: $this->personId,
            branchId: $branchId,
            lines: $lines,
            payments: [],
            discountMinor: $totals['discount']->amountMinor,
            discountReason: $this->discountReason,
            note: $this->note,
            promoCode: $this->promoCode !== '' ? $this->promoCode : null,
            skipFee: $this->skipFee && $totals['fee'] !== null,
            gift: $this->gift,
            products: $products,
            discountApprovedBy: $this->discountApprovedBy !== null && $totals['percent'] <= $this->discountApprovedPercent ? $this->discountApprovedBy : null,
            broughtBy: $this->broughtBy !== '' ? (int) $this->broughtBy : null,
        ), $totals['percent'], $follow);
    }

    /**
     * Remet dans le ticket le panier d'un pro-forma (« Transformer en vente ») : client, offres,
     * produits, remise (avec l'accord du gérant donné pour le pro-forma), code promo, coach, note.
     * Les prix sont ceux du jour ; le ticket dit si le total a changé depuis le pro-forma.
     */
    private function restoreQuote(string $publicId, Clients $clients, string $today): void
    {
        $quote = SaleQuote::query()->where('public_id', $publicId)->first();
        if ($quote === null) {
            $this->quoteRef = '';

            return;
        }
        $sold = app(Quotes::class)->sale($quote);
        if ($sold !== null) {
            $this->error = __('sales::sales.errors.quote_sold', ['reference' => $sold->reference(app(BranchCodes::class)->code($sold->branch_id))]);
            $this->quoteRef = '';

            return;
        }
        $cart = $quote->cart;
        $client = $quote->person_id !== null ? $clients->findById($quote->person_id) : null;
        $this->personId = $client?->id;
        $this->clientRef = $client !== null ? $client->code : '';
        $this->walkIn = $client === null;
        $lines = [];
        foreach ($cart['lines'] as $line) {
            $lines[] = ['offer' => $line['offer'], 'startsOn' => max($line['starts_on'], $today), 'follow' => $line['follow'], 'change' => false];
        }
        $this->lines = $lines !== [] ? $lines : [self::line('', $today)];
        $this->active = 0;
        $this->picked = '';
        $this->basket = $cart['products'];
        $percent = $cart['discount_percent'];
        $this->discountPercent = $percent > 0 ? (string) $percent : '';
        $this->discountReason = $cart['discount_reason'] ?? '';
        $key = '';
        foreach (self::DISCOUNT_REASONS as $preset) {
            if ($this->discountReason !== '' && $this->discountReason === __('sales::sales.desk.disc.reasons.'.$preset)) {
                $key = $preset;
            }
        }
        $this->discountReasonKey = $this->discountReason === '' ? '' : ($key !== '' ? $key : 'other');
        if ($cart['discount_approved_by'] !== null) {
            $this->discountApprovedBy = $cart['discount_approved_by'];
            $this->discountApprovedPercent = $percent;
            $this->discountApprovedAt = $quote->created_at->toIso8601String();
        }
        $this->promoCode = $cart['promo_code'] ?? '';
        $this->codeInput = $this->promoCode;
        $this->codeOk = $this->promoCode !== '';
        $this->skipFee = $cart['skip_fee'];
        $this->broughtBy = $cart['brought_by'] !== null ? (string) $cart['brought_by'] : '';
        $this->note = $cart['note'] ?? '';
        $this->fromQuote = $quote->public_id;
    }

    /**
     * La caisse d'ici : ouverte (avec son fond) ou pas encore ; dans ce cas, le ticket propose de
     * l'ouvrir dès qu'il y a des espèces à encaisser.
     *
     * @return array{drawerOpen: bool, drawerFund: ?Money, usesCash: bool, drawerLast: ?Money, drawerLastWhen: string, drawerChoices: list<array{value: int, label: string}>}
     */
    private function drawerPanel(?int $branchId, ?Sale $sale, string $locale): array
    {
        $me = auth()->id();
        $none = ['drawerOpen' => true, 'drawerFund' => null, 'usesCash' => false, 'drawerLast' => null, 'drawerLastWhen' => '', 'drawerChoices' => []];
        if ($branchId === null || $sale !== null || ! is_int($me)) {
            return $none;
        }
        $drawers = app(CashDrawers::class);
        $session = $drawers->here($branchId, $me);
        if ($session !== null) {
            return ['drawerFund' => $session->float()] + $none;
        }
        $last = $drawers->lastClosing($branchId, $drawers->station(), $me);
        $currency = app(CashRules::class)->currency();
        $digits = Money::zero($currency)->currency->minorDigits;
        $step = $digits === 0 ? 5_000 : 50 * 10 ** $digits;
        $base = $last !== null ? $last->left_minor : 4 * $step;
        $choices = array_values(array_unique(array_filter([$base - $step, $base, $base + $step], fn (int $v): bool => $v >= 0)));

        return [
            'drawerOpen' => false,
            'drawerFund' => null,
            'usesCash' => $this->usesCash(),
            'drawerLast' => $last?->left(),
            'drawerLastWhen' => $last !== null ? app(CashReport::class)->when($last->created_at, $branchId, $locale) : '',
            'drawerChoices' => array_map(fn (int $v): array => ['value' => $v, 'label' => Money::of($v, $currency)->format($locale)], $choices),
        ];
    }

    /** Le ticket encaisse-t-il des espèces (un seul moyen, ou une part en plusieurs moyens) ? */
    private function usesCash(): bool
    {
        if ($this->gift) {
            return false;
        }
        if (! $this->splitPay) {
            return ($this->payments[0]['method'] ?? '') === PaymentMethod::Cash->value;
        }
        foreach ($this->payments as $payment) {
            if ($payment['method'] === PaymentMethod::Cash->value && trim($payment['amount']) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * L'ardoise du client dans la salle : ce qu'il doit sur quel plafond (sur sa carte), si ses
     * produits peuvent y aller, et la vente qui vient d'y être mise.
     *
     * @return array{tabOn: bool, tabDue: ?Money, tabLimit: ?Money, soldTab: bool, tabUrl: ?string, tabPaper: ?Receipt}
     */
    private function tabPanel(?int $branchId, ?Sale $sale, string $locale): array
    {
        $none = ['tabOn' => false, 'tabDue' => null, 'tabLimit' => null, 'soldTab' => false, 'tabUrl' => null, 'tabPaper' => null];
        if ($branchId === null || $this->personId === null) {
            return $none;
        }
        $rules = app(TabRules::class);
        $tab = $sale?->tab_id !== null
            ? SaleTab::query()->withoutGlobalScope('branch')->with(Tabs::WITH)->find($sale->tab_id)
            : app(Tabs::class)->open($this->personId, $branchId);
        if (! $rules->enabled($branchId) && $tab === null) {
            return $none;
        }
        $currency = $tab->currency ?? (string) app(Settings::class)->get('organization.currency');

        return [
            'tabOn' => $rules->enabled($branchId) && Gate::allows('sales.sell'),
            'tabDue' => $tab?->due(),
            'tabLimit' => $rules->limit($branchId, $currency),
            'soldTab' => $sale?->tab_id !== null,
            'tabUrl' => $tab !== null ? route('tabs.index', ['ardoise' => $tab->public_id]) : null,
            // Vente mise sur l'ardoise : à droite, le relevé de l'ardoise plutôt que le reçu de la vente.
            'tabPaper' => $sale?->tab_id !== null && $tab !== null ? app(TabStatement::class)->receipt($tab, $locale) : null,
        ];
    }

    /** Une erreur ? Le vendeur annule la vente qu'il vient d'encaisser, dans les 15 minutes, sans code. */
    public function openCancel(): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->reset('cancelWhy', 'cancelOther', 'cancelError');
        $this->cancelling = true;
    }

    public function pickCancelWhy(string $key): void
    {
        $why = RefundReason::tryFrom($key);
        $this->cancelWhy = $why !== null && in_array($why, RefundReason::forCancel(), true) ? $why->value : '';
    }

    public function cancelSale(CancelSale $cancel): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->cancelError = '';
        $sale = $this->sold !== '' ? Sale::query()->where('public_id', $this->sold)->first() : null;
        $why = RefundReason::tryFrom($this->cancelWhy);
        if ($sale === null) {
            return;
        }
        if ($why === null) {
            $this->cancelError = __('sales::sales.errors.refund_why_required');

            return;
        }
        try {
            $id = auth()->id();
            $cancel->handle($sale, $why, $this->cancelOther, is_int($id) ? $id : null);
            $this->cancelling = false;
        } catch (SaleRefused $e) {
            $this->cancelError = $e->getMessage();
        }
    }

    /** Le reçu de la vente encaissée : l'envoyer par e-mail à la demande (salle sans envoi automatique). */
    public function emailReceipt(EmailSaleReceipt $email): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $sale = $this->sold !== '' ? Sale::query()->where('public_id', $this->sold)->first() : null;
        if ($sale === null) {
            return;
        }
        $to = $email->handle($sale, asked: true);
        $this->emailedTo = $to ?? '';
    }

    /**
     * Annuler la vente encaissée : possible pour le vendeur jusqu'à quelle heure ; une fois annulée,
     * ce qu'il faut rendre au client, moyen par moyen.
     *
     * @return array{canCancel: bool, cancelUntil: string, cancelReasons: list<RefundReason>, cancelled: bool, giveBack: list<string>}
     */
    private function cancelPanel(?Sale $sale, BranchClock $clock, string $locale): array
    {
        if ($sale === null) {
            return ['canCancel' => false, 'cancelUntil' => '', 'cancelReasons' => [], 'cancelled' => false, 'giveBack' => []];
        }
        $returns = app(SaleReturns::class);
        $id = auth()->id();
        $cancelled = $sale->status() === SaleStatus::Cancelled;
        $giveBack = [];
        if ($cancelled) {
            foreach ($sale->payments->where('amount_minor', '<', 0) as $payment) {
                $giveBack[] = __('sales::sales.history.paid_by', ['amount' => Money::of(-$payment->amount_minor, $sale->currency)->format($locale), 'method' => SaleHistory::by($payment->method)]);
            }
        }

        return [
            'canCancel' => $returns->cancelRefusal($sale, is_int($id) ? $id : null) === null,
            'cancelUntil' => $returns->cancelUntil($sale)->setTimezone($clock->timezone($sale->branch_id))->settings(['locale' => $locale])->isoFormat('LT'),
            'cancelReasons' => RefundReason::forCancel(),
            'cancelled' => $cancelled,
            'giveBack' => $giveBack,
        ];
    }

    /**
     * Ce qu'on fait du reçu une fois encaissé : l'aperçu du papier, l'impression, WhatsApp, l'e-mail.
     *
     * @return array{receipt: Receipt|null, printUrl: string, whatsApp: string, emailTo: string|null, emailAuto: bool}
     */
    private function receiptActions(?Sale $sale, string $locale): array
    {
        if ($sale === null) {
            return ['receipt' => null, 'printUrl' => '', 'whatsApp' => '', 'emailTo' => null, 'emailAuto' => false];
        }
        $sheet = app(ReceiptSheet::class);

        return [
            'receipt' => $sheet->for($sale, $locale),
            'printUrl' => route('sales.receipt', ['sale' => $sale->public_id, 'imprimer' => 1]),
            'whatsApp' => $sheet->whatsApp($sale, $locale),
            'emailTo' => app(EmailSaleReceipt::class)->address($sale),
            'emailAuto' => app(ReceiptSettings::class)->emailAuto($sale->branch_id),
        ];
    }

    /**
     * Les lignes du ticket : ce qui est vendu, sur quelle période, et pourquoi ce prix ; et, pour
     * choisir le début, ce que chaque choix coûte au client (jours perdus, jours non couverts).
     *
     * @param  array<string, PriceQuote>  $quotes
     * @return list<array{index: int, quote: PriceQuote|null, active: bool, period: string, start: string, startsOn: string, today: bool, after: string|null, afterOn: bool, custom: bool, dated: bool, end: string|null, lost: int, lostToday: int, gap: array{0: string, 1: string}|null, max: string|null, change: bool}>
     */
    private function ticket(array $quotes, ?HolderStanding $standing, string $today, ?int $branchId, string $locale): array
    {
        $plan = $branchId !== null ? $this->plan($quotes, $standing, $today, $branchId) : [];
        $rows = [];
        foreach ($this->lines as $i => $line) {
            $quote = $quotes[$line['offer']] ?? null;
            $row = $plan[$i] ?? ['start' => $line['startsOn'], 'after' => null, 'end' => null, 'lost' => 0, 'lostToday' => 0, 'gap' => null, 'max' => null, 'change' => false];
            $afterOn = ! $row['change'] && $row['after'] !== null && $row['start'] === $row['after'];
            $rows[] = [
                'index' => $i,
                'quote' => $quote,
                'active' => $i === $this->active,
                'period' => $quote !== null ? $this->period($quote, $row['start'], $today, $locale) : '',
                'start' => $row['start'],
                'startsOn' => $line['startsOn'],
                'today' => ! $afterOn && ! $row['change'] && $row['start'] === $today,
                'after' => $row['after'],
                'afterOn' => $afterOn,
                'custom' => ! $afterOn && ! $row['change'] && $row['start'] !== $today,
                'dated' => $quote !== null && $quote->offer->kind !== OfferKind::Single,
                'end' => $row['end'],
                'lost' => $row['lost'],
                'lostToday' => $row['lostToday'],
                'gap' => $row['gap'],
                'max' => $row['max'],
                'change' => $row['change'],
            ];
        }

        return $rows;
    }

    /**
     * Le début de chaque ligne. Un abonnement s'enchaîne par défaut sur ce que le client a déjà payé,
     * et sur les abonnements des lignes précédentes du même ticket ; un début choisi reste tel quel.
     * Pour chaque ligne : les jours déjà payés qu'elle chevauche (perdus) et le trou avant elle.
     *
     * @param  array<string, PriceQuote>  $quotes
     * @return array<int, array{start: string, after: string|null, end: string|null, lost: int, lostToday: int, gap: array{0: string, 1: string}|null, max: string, change: bool}>
     */
    private function plan(array $quotes, ?HolderStanding $standing, string $today, int $branchId): array
    {
        $entitlements = app(Entitlements::class);
        $coverage = new HolderStanding(coveredUntil: $standing?->coveredUntil, coverage: $standing->coverage ?? []);
        $window = CarbonImmutable::parse($today)->addDays($entitlements->presaleDays($branchId))->toDateString();
        $plan = [];
        foreach ($this->lines as $i => $line) {
            $quote = $quotes[$line['offer']] ?? null;
            $membership = $quote !== null && $quote->offer->kind === OfferKind::Membership;
            $after = $membership ? $coverage->nextStart($today) : null;
            // Changement de formule : aujourd'hui, et l'abonnement en cours s'arrête hier (aucun jour perdu).
            $change = $membership && $line['change'];
            $start = match (true) {
                $change => $today,
                $line['follow'] && $after !== null => $after,
                default => $line['startsOn'],
            };
            $end = $quote !== null && $quote->offer->kind !== OfferKind::Single
                ? $entitlements->lastDay(CarbonImmutable::parse($start), $quote->offer->kind, $quote->offer->durationValue, $quote->offer->durationUnit)?->toDateString()
                : null;
            $plan[$i] = [
                'start' => $start,
                'after' => $after,
                'end' => $end,
                'lost' => $membership && ! $change ? $coverage->overlapFrom($start) : 0,
                'lostToday' => $membership ? $coverage->overlapFrom($today) : 0,
                'gap' => $membership && $start > $today ? $coverage->gapBefore($start, $today) : null,
                'max' => $after !== null && $after > $window ? $after : $window,
                'change' => $change,
            ];
            // Un deuxième abonnement dans le même ticket s'enchaîne sur le premier.
            if ($membership && $end !== null) {
                $periods = $coverage->coverage;
                $periods[] = [$start, $end];
                usort($periods, fn (array $a, array $b): int => strcmp($a[0], $b[0]));
                $coverage = new HolderStanding(coveredUntil: max($coverage->coveredUntil ?? $end, $end), coverage: self::merge($periods));
            }
        }

        return $plan;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $periods  dans l'ordre des débuts
     * @return list<array{0: string, 1: string}>
     */
    private static function merge(array $periods): array
    {
        $merged = [];
        foreach ($periods as [$from, $to]) {
            $last = array_key_last($merged);
            if ($last !== null && $from <= CarbonImmutable::parse($merged[$last][1])->addDay()->toDateString()) {
                $merged[$last][1] = max($merged[$last][1], $to);
            } else {
                $merged[] = [$from, $to];
            }
        }

        return $merged;
    }

    /**
     * @return array{offer: string, startsOn: string, follow: bool, change: bool}
     */
    private static function line(string $offer, string $today): array
    {
        return ['offer' => $offer, 'startsOn' => $today, 'follow' => true, 'change' => false];
    }

    /**
     * Les produits du panier pour le ticket : quantité, total, et ce que la vente laisse en stock.
     *
     * @param  array<string, SellableProduct>  $products
     * @return list<array{id: string, name: string, unit: string, total: string, quantity: int, after: int, low: bool, negative: bool}>
     */
    private function basketRows(array $products, string $locale): array
    {
        $rows = [];
        $held = $this->heldPrices();
        foreach ($this->basket as $publicId => $quantity) {
            $product = $products[$publicId] ?? null;
            if ($product === null) {
                continue;
            }
            $after = $product->stock - $quantity;
            $price = $held?->product($publicId, $product->price) ?? $product->price;
            $rows[] = [
                'id' => $product->publicId,
                'name' => $product->name,
                'unit' => $price->format($locale),
                'total' => Money::of($price->amountMinor * $quantity, $price->currency->code)->format($locale),
                'quantity' => $quantity,
                'after' => $after,
                'low' => $product->lowAfter($quantity),
                'negative' => $after < 0,
            ];
        }

        return $rows;
    }

    /**
     * Les tuiles des produits du rayon choisi, filtrées par la recherche (nom, code, code-barres).
     *
     * @param  list<SellableProduct>  $products
     * @return list<array{id: string, name: string, price: string, photo: string|null, icon: string, stock: int, state: string, inBasket: int}>
     */
    private function productTiles(array $products, string $locale): array
    {
        if ($this->walkIn === false && $this->shelf === 'offers') {
            return [];
        }
        $term = mb_strtolower(trim($this->offerSearch));
        $tiles = [];
        foreach ($products as $product) {
            if (! in_array($this->shelf, ['all', 'offers'], true) && $product->category !== $this->shelf) {
                continue;
            }
            if ($term !== '' && ! str_contains(mb_strtolower($product->name), $term) && mb_strtolower($product->code) !== $term && $product->barcode !== trim($this->offerSearch)) {
                continue;
            }
            $tiles[] = [
                'id' => $product->publicId,
                'name' => $product->name,
                'price' => $product->price->format($locale),
                'photo' => $product->photoUrl,
                'icon' => $product->icon,
                'stock' => $product->stock,
                'state' => match (true) {
                    $product->stock < 0 => 'negative',
                    $product->threshold > 0 && $product->stock <= $product->threshold => 'low',
                    default => 'ok',
                },
                'inBasket' => $this->basket[$product->publicId] ?? 0,
            ];
        }

        return $tiles;
    }

    /**
     * Les rayons : tout, les formules (pas pour un client de passage), puis chaque famille de produits.
     *
     * @param  list<array<string, mixed>>  $tiles
     * @param  list<SellableProduct>  $products
     * @return list<array{key: string, label: string, count: int}>
     */
    private function shelves(array $tiles, array $products): array
    {
        if ($products === []) {
            return [];
        }
        $shelves = [['key' => 'all', 'label' => __('sales::sales.desk.shelf.all'), 'count' => ($this->walkIn ? 0 : count($tiles)) + count($products)]];
        if (! $this->walkIn && $tiles !== []) {
            $shelves[] = ['key' => 'offers', 'label' => __('sales::sales.desk.shelf.offers'), 'count' => count($tiles)];
        }
        $families = [];
        foreach ($products as $product) {
            $families[$product->category] ??= ['key' => $product->category, 'label' => $product->categoryLabel, 'count' => 0];
            $families[$product->category]['count']++;
        }
        $order = ['drink', 'supplement', 'accessory', 'other'];
        uksort($families, fn (string $a, string $b): int => array_search($a, $order, true) <=> array_search($b, $order, true));

        return [...$shelves, ...array_values($families)];
    }

    /**
     * La remise à la caisse : pourcentages proposés, part de l'accueil, motifs, et le code du
     * gérant quand la remise dépasse ce que le vendeur accorde seul.
     *
     * @return array{discountSteps: list<int>, discountFree: int, discountMax: int, discountReasons: array<string, string>, discountNeedsCode: bool, discountApprovers: array<int, string>, discountApprovedName: string, discountApprovedTime: string}
     */
    private function discountPanel(?int $branchId, StaffApprovals $approvals, BranchClock $clock): array
    {
        $limits = app(DiscountLimits::class);
        $percent = (int) preg_replace('/\D/', '', $this->discountPercent);
        $free = $branchId !== null ? $limits->free($branchId) : 0;
        $needsCode = $branchId !== null && ! $this->gift && $percent > $free && ! Gate::allows('sales.discount');
        $approved = $needsCode && $this->discountApprovedBy !== null && $percent <= $this->discountApprovedPercent;
        $reasons = [];
        foreach (self::DISCOUNT_REASONS as $key) {
            $reasons[$key] = __('sales::sales.desk.disc.reasons.'.$key);
        }

        return [
            'discountSteps' => $branchId !== null ? $limits->steps($branchId) : [],
            'discountFree' => $free,
            'discountMax' => $branchId !== null ? $limits->max($branchId) : 0,
            'discountReasons' => $reasons,
            'discountNeedsCode' => $needsCode && ! $approved,
            'discountApprovers' => $needsCode && ! $approved ? $approvals->approvers($branchId, 'sales.discount') : [],
            'discountApprovedName' => $approved ? $this->staffName($this->discountApprovedBy) : '',
            'discountApprovedTime' => $approved && $this->discountApprovedAt !== ''
                ? CarbonImmutable::parse($this->discountApprovedAt)->setTimezone($clock->timezone($branchId))->format('H:i')
                : '',
        ];
    }

    /**
     * « Amené par » : les coachs de la salle.
     *
     * @return array<int, string>
     */
    private function coaches(int $branchId): array
    {
        $staff = app(StaffDirectory::class);
        $names = $staff->names($staff->activeIdsWithRole(Role::Coach, $branchId));
        asort($names);

        return $names;
    }

    private function staffName(int $staffId): string
    {
        return app(StaffDirectory::class)->names([$staffId])[$staffId] ?? '';
    }

    /** La ligne qui change de formule, s'il y en a une. */
    private function changeIndex(): ?int
    {
        foreach ($this->lines as $i => $line) {
            if ($line['change']) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Le changement de formule que permettrait cette ligne (un abonnement, au prix de la ligne) ;
     * null si ce n'est pas un abonnement ou si le client n'en a pas en cours ici.
     *
     * @param  array<string, PriceQuote>  $quotes
     */
    private function changeFor(int $index, array $quotes, int $branchId, PlanChanges $changes): ?PlanChangeQuote
    {
        $quote = $quotes[$this->lines[$index]['offer'] ?? ''] ?? null;
        if ($this->personId === null || $quote === null || $quote->offer->kind !== OfferKind::Membership) {
            return null;
        }

        return $changes->quote($this->personId, $branchId, $quote->price);
    }

    /** Ce que le gérant a confirmé : ce client, cet abonnement remplacé, cette nouvelle formule. */
    private function approvalKey(PlanChangeQuote $change, int $index): string
    {
        return $this->personId.':'.$change->right->id.':'.($this->lines[$index]['offer'] ?? '');
    }

    /** Plus de changement de formule (autre client, formule offerte) : la ligne revient « à la suite ». */
    private function dropChange(): void
    {
        foreach (array_keys($this->lines) as $i) {
            if ($this->lines[$i]['change']) {
                $this->lines[$i]['change'] = false;
                $this->lines[$i]['follow'] = true;
            }
        }
        $this->clearApproval();
    }

    /** « Du 15 déc. au 14 janv. », « Du 15 déc. au 14 mars · 10 séances », « Entrée aujourd'hui ». */
    private function period(PriceQuote $quote, string $startsOn, string $today, string $locale): string
    {
        $offer = $quote->offer;
        $start = CarbonImmutable::parse($startsOn);
        $year = CarbonImmutable::parse($today)->year;
        $day = fn (CarbonImmutable $d, bool $withYear): string => $d->settings(['locale' => $locale])->isoFormat($withYear ? 'D MMM YYYY' : 'D MMM');
        if ($offer->kind === OfferKind::Single) {
            return $startsOn === $today ? __('sales::sales.desk.entry_today') : __('sales::sales.desk.entry_on', ['day' => $day($start, $start->year !== $year)]);
        }
        $end = app(Entitlements::class)->lastDay($start, $offer->kind, $offer->durationValue, $offer->durationUnit);
        // L'année se dit une fois, à la fin : « du 10 déc. au 9 janv. 2027 », « du 10 janv. au 9 févr. 2027 ».
        $text = $end === null
            ? __('sales::sales.desk.period_open', ['from' => $day($start, $start->year !== $year)])
            : __('sales::sales.desk.period', [
                'from' => $day($start, $start->year !== $year && $start->year !== $end->year),
                'to' => $day($end, $end->year !== $year),
            ]);

        return $offer->kind === OfferKind::Pass && $offer->durationLabel !== '' ? $text.' · '.$offer->durationLabel : $text;
    }

    private function standing(string $today): ?HolderStanding
    {
        if ($this->personId === null || ! app()->bound(OfferHolders::class)) {
            return null;
        }

        return app(OfferHolders::class)->standing($this->personId, $today);
    }

    private function setLineOffer(string $publicId): void
    {
        if (! isset($this->lines[$this->active])) {
            return;
        }
        $this->lines[$this->active]['offer'] = $publicId;
        // Une autre formule : le changement se revoit (prix, accord du gérant donné pour l'ancienne).
        if ($this->lines[$this->active]['change']) {
            $this->lines[$this->active]['change'] = false;
            $this->lines[$this->active]['follow'] = true;
            $this->clearApproval();
        }
    }

    /**
     * @return array{off: bool, badge: array{text: string, tone: string}|null, durations: list<array{publicId: string}>}|null
     */
    private function tile(string $offerPublicId, Offers $offers, int $branchId): ?array
    {
        $tiles = app(DeskCatalog::class)->tiles(array_values($this->quotes($offers, $branchId)), $this->standing(app(BranchClock::class)->today($branchId)), '', app()->getLocale());
        foreach ($tiles as $tile) {
            if ($tile['offer'] === $offerPublicId) {
                return $tile;
            }
        }

        return null;
    }

    /**
     * @param  array<string, PriceQuote>|null  $quotes
     * @param  array<string, SellableProduct>|null  $products
     * @return array{currency: string, list: Money, reduced: Money, subtotal: Money, discount: Money, percent: int, total: Money, paid: Money, rest: Money, maxDiscount: int, credit: bool, tooHigh: bool, fee: RegistrationFee|null, feeDue: Money, change: PlanChangeQuote|null, planCredit: Money, items: int}|null
     */
    private function totals(Offers $offers, BranchContext $context, Settings $settings, ?array $quotes = null, ?array $products = null): ?array
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return null;
        }
        $currency = $this->currency($offers, $branchId);
        $quotes ??= $this->quotes($offers, $branchId);
        $list = 0;
        $subtotal = 0;
        $picked = [];
        foreach ($this->lines as $line) {
            $quote = $quotes[$line['offer']] ?? null;
            $list += $quote !== null ? $quote->offer->price->amountMinor : 0;
            $subtotal += $quote !== null ? $quote->price->amountMinor : 0;
            if ($quote !== null) {
                $picked[] = $quote;
            }
        }
        // Les produits du panier, au prix du jour : comptés dans la remise, jamais dans les frais.
        $products ??= $this->basket !== [] ? app(Stock::class)->priced(array_keys($this->basket), $branchId, app()->getLocale()) : [];
        $items = count($picked);
        $held = $this->heldPrices();
        foreach ($this->basket as $publicId => $quantity) {
            $product = $products[$publicId] ?? null;
            if ($product !== null) {
                $list += $product->price->amountMinor * $quantity;
                $subtotal += ($held?->product($publicId, $product->price) ?? $product->price)->amountMinor * $quantity;
                $items += $quantity;
            }
        }
        $max = app(DiscountLimits::class)->max($branchId);
        // Offert (direction) : toute la formule, hors plafond de l'accueil.
        $percent = $this->gift ? 100 : (int) preg_replace('/\D/', '', $this->discountPercent);
        $tooHigh = ! $this->gift && $percent > $max;
        // La remise se calcule sur les offres ; au-delà du plafond, la vente sera refusée.
        $discount = $percent > 0 ? min($subtotal, Money::of($subtotal, $currency)->percentage(min($percent, 100) * 100)->amountMinor) : 0;
        // Un nouveau client qui prend un abonnement ou un carnet paie les frais d'inscription, à part.
        $standing = $picked !== [] ? $this->standing(app(BranchClock::class)->today($branchId)) : null;
        $fee = $standing !== null && $standing->isNew ? $offers->registrationFee($branchId, $picked, app()->getLocale()) : null;
        $feeDue = $fee !== null && ! $this->skipFee && ! $this->gift ? $fee->due()->amountMinor : 0;
        $feeDue = $held?->fee($feeDue) ?? $feeDue;
        $subtotal += $feeDue;
        // Changement de formule : l'avoir (jours payés restants de l'abonnement remplacé) baisse le total.
        $changeIndex = $this->gift ? null : $this->changeIndex();
        $change = $changeIndex !== null ? $this->changeFor($changeIndex, $quotes, $branchId, app(PlanChanges::class)) : null;
        $change = $change !== null && $change->allowed() ? $change : null;
        $planCredit = $change !== null ? $change->credit->amountMinor : 0;
        $total = max(0, $subtotal - $discount - $planCredit);
        $paid = $this->splitPay || trim($this->payments[0]['amount'] ?? '') !== '' ? $this->paidMinor($currency) : $total;

        return [
            'currency' => $currency,
            'list' => Money::of($list, $currency),
            'reduced' => Money::of($list - $subtotal, $currency),
            'subtotal' => Money::of($subtotal, $currency),
            'discount' => Money::of($discount, $currency),
            'percent' => $percent,
            'total' => Money::of($total, $currency),
            'paid' => Money::of($paid, $currency),
            'rest' => Money::of($total - $paid, $currency),
            'maxDiscount' => $max,
            // Personne à qui faire crédit pour un client de passage.
            'credit' => $this->personId !== null && (bool) $settings->get('sales.allow_credit', $branchId),
            'tooHigh' => $tooHigh,
            'fee' => $fee,
            'feeDue' => Money::of($feeDue, $currency),
            'change' => $change,
            'planCredit' => Money::of($planCredit, $currency),
            'items' => $items,
        ];
    }

    /**
     * Ce que ce client peut acheter ici, chacune à son meilleur prix (avec le code promo donné), par durée.
     *
     * @return array<string, PriceQuote>
     */
    private function quotes(Offers $offers, int $branchId): array
    {
        $out = [];
        $held = $this->heldPrices();
        foreach ($offers->quotesFor($branchId, $this->personId, app()->getLocale(), $this->promoCode !== '' ? $this->promoCode : null) as $quote) {
            $out[$quote->offer->publicId] = $held?->offer($quote) ?? $quote;
        }

        return $out;
    }

    /** Les prix garantis du pro-forma qu'on transforme en vente, s'il en a encore. */
    private function heldPrices(): ?HeldPrices
    {
        if ($this->fromQuote === '' || $this->sold !== '') {
            return null;
        }
        $quote = SaleQuote::query()->where('public_id', $this->fromQuote)->first();

        return $quote !== null ? HeldPrices::of($quote, app(BranchClock::class)->today($quote->branch_id)) : null;
    }

    /** Retire des lignes une offre que ce client ne peut pas acheter (réservée à une convention). */
    private function dropUnavailable(Offers $offers, BranchContext $context): void
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return;
        }
        $quotes = $this->quotes($offers, $branchId);
        foreach ($this->lines as $i => $line) {
            if ($line['offer'] !== '' && ! isset($quotes[$line['offer']])) {
                $this->lines[$i]['offer'] = '';
            }
        }
        if ($this->picked !== '' && ! in_array($this->picked, array_map(fn (PriceQuote $q): string => $q->offer->offerPublicId, $quotes), true)) {
            $this->picked = '';
        }
    }

    private function currency(Offers $offers, int $branchId): string
    {
        $first = $offers->forBranch($branchId)[0] ?? null;

        return $first !== null ? $first->price->currency->code : (string) app(Settings::class)->get('organization.currency');
    }

    private function paidMinor(string $currency): int
    {
        $sum = 0;
        foreach ($this->payments as $i => $payment) {
            if (! $this->splitPay && $i > 0) {
                continue;
            }
            $sum += $this->minor($payment['amount'], $currency);
        }

        return $sum;
    }

    private function minor(string $amount, string $currency): int
    {
        if (trim($amount) === '') {
            return 0;
        }
        try {
            return Money::fromDecimal($amount, $currency)->amountMinor;
        } catch (InvalidArgumentException) {
            return 0;
        }
    }
}
