<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\BranchCard;
use App\Modules\Sales\Actions\ChangeOutCategories;
use App\Modules\Sales\Actions\SaveAcceptedMethod;
use App\Modules\Sales\Actions\SaveCashRule;
use App\Modules\Sales\Actions\SaveDiscountLimit;
use App\Modules\Sales\Actions\SaveEmecefAccount;
use App\Modules\Sales\Actions\SaveQuoteRule;
use App\Modules\Sales\Actions\SaveReceiptSetting;
use App\Modules\Sales\Actions\SaveTabRule;
use App\Modules\Sales\Actions\SwitchCashAlert;
use App\Modules\Sales\Actions\SwitchEmecef;
use App\Modules\Sales\Data\OutCategory;
use App\Modules\Sales\Data\Receipt;
use App\Modules\Sales\Data\ReceiptLayout;
use App\Modules\Sales\Enums\CashOutCategory;
use App\Modules\Sales\Enums\EmecefMode;
use App\Modules\Sales\Enums\EmecefTaxGroup;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\ReceiptFormat;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Presenters\AmountInWords;
use App\Modules\Sales\Queries\AcceptedMethods;
use App\Modules\Sales\Queries\AlertGrid;
use App\Modules\Sales\Queries\CashRules;
use App\Modules\Sales\Queries\Denominations;
use App\Modules\Sales\Queries\DiscountLimits;
use App\Modules\Sales\Queries\Emecef;
use App\Modules\Sales\Queries\OutCategories;
use App\Modules\Sales\Queries\QuoteRules;
use App\Modules\Sales\Queries\ReceiptSettings;
use App\Modules\Sales\Queries\TabRules;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Réglages › Caisse (direction) : le reçu, les remises, la journée de caisse, l'ardoise, le pro-forma,
 * les moyens de paiement et qui est prévenu, pour toutes les salles ou pour une salle. Chaque champ
 * s'enregistre en quittant la case ; vide, il reprend la valeur de toutes les salles. L'aperçu
 * montre le reçu tel qu'il sortira de l'imprimante.
 */
#[Layout('layouts::admin')]
final class SalesSettings extends Component
{
    private const string ABILITY = 'sales.configure';

    /** Les cases de « Qui est prévenu » changent des règles de notification. */
    private const string TEAM_ABILITY = 'notifications.manage_branch_rules';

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

    /** La case « Ajouter une catégorie de sortie » est ouverte. */
    public bool $addingCategory = false;

    public string $newCategory = '';

    /** e-MECeF de la salle choisie : l'IFU, le serveur et le groupe de taxe ; le jeton n'est jamais relu. */
    public string $emecefIfu = '';

    public string $emecefToken = '';

    public string $emecefMode = 'test';

    public string $emecefGroup = 'E';

    public function mount(ReceiptSettings $receipts, Emecef $emecef): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->readOwn($receipts);
        $this->readEmecef($emecef);
    }

    public function pick(?int $branchId, Branches $branches, ReceiptSettings $receipts, Emecef $emecef): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        abort_if($branchId !== null && ! $branches->exists($branchId), 404);
        $this->branchId = $branchId;
        $this->reset('notice', 'error');
        $this->readOwn($receipts);
        $this->readEmecef($emecef);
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

    /** Pro-forma : prix garantis pendant sa validité, ou toujours au prix du jour. */
    public function switchQuoteHold(SaveQuoteRule $save, QuoteRules $rules): void
    {
        $this->saveQuote('hold', ! $rules->effective($this->branchId)['hold'], $save);
    }

    /** Pro-forma : combien de jours il reste valable. */
    public function pickQuoteDays(int $days, SaveQuoteRule $save): void
    {
        $this->saveQuote('days', $days, $save);
    }

    /** « Comme toutes les salles » pour une règle du pro-forma. */
    public function inheritQuote(string $field, SaveQuoteRule $save): void
    {
        abort_unless(in_array($field, ['days', 'hold'], true), 404);
        $this->saveQuote($field, null, $save);
    }

    /** Journée de caisse : seuil du code du gérant (out), écart toléré (gap), écart pour la direction (direction), heure du rappel (hour). */
    public function pickCashRule(string $field, int $value, SaveCashRule $save): void
    {
        abort_unless(in_array($field, ['out', 'gap', 'direction', 'hour'], true), 404);
        $this->saveCash($field, $value, $save);
    }

    /** « Comme toutes les salles » pour une règle de la journée de caisse. */
    public function inheritCashRule(string $field, SaveCashRule $save): void
    {
        abort_unless(in_array($field, ['out', 'gap', 'direction', 'hour'], true), 404);
        $this->saveCash($field, null, $save);
    }

    public function openCategory(): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->reset('newCategory', 'error', 'errorField');
        $this->addingCategory = true;
    }

    public function closeCategory(): void
    {
        $this->reset('newCategory', 'addingCategory', 'error', 'errorField');
    }

    public function addCategory(ChangeOutCategories $change): void
    {
        $this->changeCategories(function () use ($change): void {
            $change->add($this->branchId, $this->newCategory, app()->getLocale(), $this->actorId());
            $this->reset('newCategory', 'addingCategory');
        });
    }

    /** Remet une catégorie de NOGYM retirée. */
    public function restoreCategory(string $key, ChangeOutCategories $change): void
    {
        $category = CashOutCategory::tryFrom($key);
        abort_if($category === null, 404);
        $this->changeCategories(fn () => $change->restore($this->branchId, $category, $this->actorId()));
    }

    public function removeCategory(string $key, ChangeOutCategories $change): void
    {
        $this->changeCategories(fn () => $change->remove($this->branchId, $key, $this->actorId()));
    }

    /** « Comme toutes les salles » pour la liste des catégories de sortie. */
    public function inheritCategories(ChangeOutCategories $change): void
    {
        if ($this->branchId !== null) {
            $this->changeCategories(fn () => $change->forget((int) $this->branchId, $this->actorId()));
        }
    }

    /** Moyens de paiement acceptés : une salle prend ou ne prend plus un moyen au comptoir. */
    public function switchMethod(int $branchId, string $method, SaveAcceptedMethod $save, AcceptedMethods $methods, Branches $branches): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $picked = PaymentMethod::tryFrom($method);
        abort_if($picked === null || ! $branches->exists($branchId), 404);
        $this->reset('notice', 'error', 'errorField');
        try {
            $save->handle($branchId, $picked, ! in_array($picked, $methods->forBranch($branchId), true), $this->actorId());
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'method';

            return;
        }
        $this->notice = Translate::text('sales::sales.receipt_settings.saved');
    }

    /**
     * Une case de « Qui est prévenu » : un rôle prévenu ou non d'un événement de caisse, dans la
     * salle choisie ou, pour « Toutes les salles », dans chacune (une case mixte s'allume partout).
     */
    public function alert(string $row, string $who, AlertGrid $grid, SwitchCashAlert $switch, Branches $branches): void
    {
        abort_unless(Gate::allows(self::ABILITY) && Gate::allows(self::TEAM_ABILITY), 403);
        abort_unless(AlertGrid::ruleCode($row) !== null && in_array($who, AlertGrid::WHO, true), 404);
        $ids = $this->alertBranchIds($branches);
        $state = $grid->for($ids);
        $now = collect($state)->flatten(1)->firstWhere('row', $row)['state'][$who] ?? 'off';
        $this->reset('notice', 'error', 'errorField');
        try {
            $switch->handle($ids, $row, $who, $now !== 'on', $this->actorId());
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'alert';

            return;
        }
        $this->notice = Translate::text('sales::sales.alerts_grid.'.($now === 'on' ? 'off' : 'on'), [
            'who' => Translate::text('sales::sales.alerts_grid.who.'.$who),
            'event' => Translate::text('sales::sales.alerts_grid.rows.'.$row.'.label'),
        ]);
    }

    /** e-MECeF : enregistre l'IFU, le jeton, le serveur et le groupe de taxe de la salle (sans l'allumer). */
    public function saveEmecef(SaveEmecefAccount $save, Emecef $emecef): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        abort_if($this->branchId === null, 404);
        $mode = EmecefMode::tryFrom($this->emecefMode);
        $group = EmecefTaxGroup::tryFrom($this->emecefGroup);
        abort_if($mode === null || $group === null, 404);
        $this->reset('notice', 'error', 'errorField');
        try {
            $save->handle($this->branchId, $this->emecefIfu, $this->emecefToken, $mode, $group, $this->actorId());
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'emecef';

            return;
        }
        $this->readEmecef($emecef);
        $this->notice = Translate::text('sales::sales.emecef.settings.saved');
    }

    /** e-MECeF : allumer (après vérification auprès de la DGI) ou couper la normalisation dans la salle. */
    public function switchEmecef(SwitchEmecef $switch, Emecef $emecef): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        abort_if($this->branchId === null, 404);
        $on = ! $emecef->enabled($this->branchId);
        $this->reset('notice', 'error', 'errorField');
        try {
            $switch->handle($this->branchId, $on, $this->actorId());
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'emecef';

            return;
        }
        $this->notice = Translate::text('sales::sales.emecef.settings.'.($on ? 'switched_on' : 'switched_off'));
    }

    /** Toute la salle reprend les réglages communs : le reçu, les remises, la journée de caisse et l'ardoise. */
    public function forget(SaveReceiptSetting $save, SaveDiscountLimit $discounts, SaveTabRule $tabs, SaveCashRule $cash, ChangeOutCategories $categories, ReceiptSettings $receipts, SaveQuoteRule $quotes): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        if ($this->branchId === null) {
            return;
        }
        $save->forget($this->branchId, $this->actorId());
        $discounts->forget($this->branchId, $this->actorId());
        $tabs->forget($this->branchId, $this->actorId());
        $quotes->forget($this->branchId, $this->actorId());
        $cash->forget($this->branchId, $this->actorId());
        $categories->forget($this->branchId, $this->actorId());
        $this->readOwn($receipts);
        $this->reset('error', 'errorField', 'addingCategory', 'newCategory');
        $this->notice = Translate::text('sales::sales.receipt_settings.forgotten');
    }

    public function render(Branches $branches, ReceiptSettings $receipts, Settings $settings, DiscountLimits $limits, TabRules $tabRules, CashRules $cashRules, OutCategories $outCategories, AcceptedMethods $accepted, AlertGrid $alerts, QuoteRules $quoteRules, Emecef $emecef): View
    {
        $emecefAccount = $this->branchId !== null ? $emecef->account($this->branchId) : null;
        $quoteOwn = $quoteRules->own($this->branchId);
        $quote = $quoteRules->effective($this->branchId);
        $discountOwn = $limits->own($this->branchId);
        $cashOwn = $cashRules->own($this->branchId);
        $categories = $outCategories->effective($this->branchId);
        $categoriesOwn = $outCategories->own($this->branchId) !== null;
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
            'overridden' => $this->branchId !== null && ($categoriesOwn || array_filter([...array_values($own), ...array_values($discountOwn), ...array_values($tabOwn), ...array_values($cashOwn), ...array_values($quoteOwn)], fn (mixed $v): bool => $v !== null && $v !== '') !== []),
            'tab' => $tab,
            'tabOwn' => $tabOwn,
            'tabLimits' => array_map(fn (int $minor): array => ['value' => $minor, 'label' => Money::of($minor, $currency)->format($locale)], collect([...TabRules::limitChoices($currency), $tab['limit']])->unique()->sort()->values()->all()),
            'tabDays' => collect([...TabRules::REMIND_CHOICES, $tab['remind']])->unique()->sort()->values()->all(),
            'discounts' => $discounts,
            'discountOwn' => $discountOwn,
            'discountChoices' => ['free' => $choices(DiscountLimits::FREE_CHOICES, $discounts['free']), 'max' => $choices(DiscountLimits::MAX_CHOICES, $discounts['max'])],
            ...$this->cashView($cashRules->effective($this->branchId), $cashOwn, $currency, $locale),
            'categories' => array_map(fn (OutCategory $c): array => ['key' => $c->key, 'label' => $c->label($locale), 'icon' => $c->icon(), 'fixed' => $c->key === CashOutCategory::Other->value], $categories),
            'categoriesOwn' => $categoriesOwn,
            'categoriesFull' => count($categories) >= OutCategories::MAX,
            'removedCategories' => array_map(fn (CashOutCategory $c): array => ['key' => $c->value, 'label' => $c->label($locale)], OutCategories::removed($categories)),
            'categoryMax' => OutCategories::NAME_MAX,
            'deskMethods' => PaymentMethod::desk(),
            'methodRows' => array_map(fn (BranchCard $b): array => ['id' => $b->id, 'name' => $b->name, 'accepted' => array_map(fn (PaymentMethod $m): string => $m->value, $accepted->forBranch($b->id))], $list),
            'coinSeries' => Denominations::for($currency) !== [] && in_array($currency, ['XOF', 'XAF', 'EUR'], true)
                ? Translate::text('sales::sales.receipt_settings.coins_series.'.$currency)
                : '',
            'preview' => $this->preview($format, $own, $inherited, $branch instanceof BranchCard ? $branch : ($list[0] ?? null), $locale, $currency),
            'quote' => $quote,
            'quoteOwn' => $quoteOwn,
            'quoteDays' => collect([...QuoteRules::DAYS_CHOICES, $quote['days']])->unique()->sort()->values()->all(),
            'alerts' => $alerts->for($this->alertBranchIds($branches)),
            'canAlerts' => Gate::allows(self::TEAM_ABILITY),
            'canAllRules' => Gate::allows('notifications.manage_rules') || Gate::allows(self::TEAM_ABILITY),
            'emecef' => $emecefAccount === null ? null : [
                'enabled' => $emecefAccount->enabled,
                'nim' => (string) $emecefAccount->nim,
                'checked' => $emecefAccount->checked_at?->setTimezone($branch instanceof BranchCard ? $branch->timezone : 'UTC')->settings(['locale' => $locale])->isoFormat('LL HH:mm') ?? '',
            ],
            'emecefModes' => EmecefMode::cases(),
            'emecefGroups' => EmecefTaxGroup::cases(),
            'limits' => ['name' => SaveReceiptSetting::NAME_MAX, 'taxId' => SaveReceiptSetting::TAX_ID_MAX, 'phone' => SaveReceiptSetting::PHONE_MAX, 'footer' => SaveReceiptSetting::FOOTER_MAX],
        ])->title(Translate::text('sales::sales.receipt_settings.title'));
    }

    /**
     * Les quatre règles de la journée de caisse, avec les choix proposés (la valeur en cours y est
     * toujours) ; les choix incohérents entre l'écart toléré et celui de la direction sont grisés.
     *
     * @param  array{out: int, gap: int, direction: int, hour: int}  $cash
     * @param  array{out: int|null, gap: int|null, direction: int|null, hour: int|null}  $own
     * @return array{cash: array{out: int, gap: int, direction: int, hour: int}, cashOwn: array{out: int|null, gap: int|null, direction: int|null, hour: int|null}, cashChoices: array{out: list<array{value: int, label: string, off: bool}>, gap: list<array{value: int, label: string, off: bool}>, direction: list<array{value: int, label: string, off: bool}>, hour: list<array{value: int, label: string, off: bool}>}}
     */
    private function cashView(array $cash, array $own, string $currency, string $locale): array
    {
        $money = fn (int $minor): string => Money::of($minor, $currency)->format($locale);
        $hour = fn (int $h): string => $h === 24
            ? Translate::text('sales::sales.receipt_settings.cash_midnight')
            : Translate::text('sales::sales.receipt_settings.cash_hour_value', ['hour' => $h]);

        return [
            'cash' => $cash,
            'cashOwn' => $own,
            'cashChoices' => [
                'out' => $this->options(CashRules::amountChoices(CashRules::OUT_CODE_CHOICES, $currency), $cash['out'], $money),
                'gap' => $this->options(CashRules::amountChoices(CashRules::GAP_TOLERANCE_CHOICES, $currency), $cash['gap'], $money, fn (int $v): bool => $v > $cash['direction']),
                'direction' => $this->options(CashRules::amountChoices(CashRules::GAP_DIRECTION_CHOICES, $currency), $cash['direction'], $money, fn (int $v): bool => $v < $cash['gap']),
                'hour' => $this->options(CashRules::REMIND_CHOICES, $cash['hour'], $hour),
            ],
        ];
    }

    /**
     * Les choix proposés, la valeur en cours comprise, du plus petit au plus grand.
     *
     * @param  list<int>  $values
     * @param  Closure(int): string  $label
     * @param  (Closure(int): bool)|null  $off
     * @return list<array{value: int, label: string, off: bool}>
     */
    private function options(array $values, int $current, Closure $label, ?Closure $off = null): array
    {
        $values = array_values(array_unique([...$values, $current]));
        sort($values);

        return array_map(fn (int $v): array => ['value' => $v, 'label' => $label($v), 'off' => $off !== null && $off($v)], $values);
    }

    /**
     * @param  'out'|'gap'|'direction'|'hour'  $field
     */
    private function saveCash(string $field, ?int $value, SaveCashRule $save): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->reset('notice', 'error', 'errorField');
        try {
            $save->handle($this->branchId, $field, $value, $this->actorId());
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'cash_'.$field;

            return;
        }
        $this->notice = Translate::text('sales::sales.receipt_settings.saved');
    }

    private function changeCategories(callable $change): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->reset('notice', 'error', 'errorField');
        try {
            $change();
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'category';

            return;
        }
        $this->notice = Translate::text('sales::sales.receipt_settings.saved');
    }

    /**
     * @param  'days'|'hold'  $field
     */
    private function saveQuote(string $field, bool|int|null $value, SaveQuoteRule $save): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->reset('notice', 'error', 'errorField');
        try {
            $save->handle($this->branchId, $field, $value, $this->actorId());
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'quote_'.$field;

            return;
        }
        $this->notice = Translate::text('sales::sales.receipt_settings.saved');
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

    private function readEmecef(Emecef $emecef): void
    {
        $account = $this->branchId !== null ? $emecef->account($this->branchId) : null;
        $this->emecefIfu = $account->ifu ?? '';
        $this->emecefToken = '';
        $this->emecefMode = $account?->mode->value ?? EmecefMode::Test->value;
        $this->emecefGroup = $account?->tax_group->value ?? EmecefTaxGroup::E->value;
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

    /**
     * Les salles que règle « Qui est prévenu » : la salle choisie, ou toutes.
     *
     * @return list<int>
     */
    private function alertBranchIds(Branches $branches): array
    {
        return $this->branchId !== null
            ? [$this->branchId]
            : array_map(fn (BranchCard $b): int => $b->id, $branches->directory());
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
