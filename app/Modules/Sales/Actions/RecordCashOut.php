<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Sales\Data\CashOutInput;
use App\Modules\Sales\Events\CashOutLarge;
use App\Modules\Sales\Events\CashOutRecorded;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\CashClosing;
use App\Modules\Sales\Models\CashOut;
use App\Modules\Sales\Models\CashSession;
use App\Modules\Sales\Queries\CashRules;
use App\Modules\Sales\Support\OutReceiptPhoto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sort de l'argent du tiroir : catégorie, motif toujours, photo du justificatif quand il y en a un.
 * Au-delà du seuil (Réglages › Caisse), un gérant l'accorde : la personne elle-même si elle en a le
 * droit, sinon le gérant dont le code de poste vient d'être vérifié.
 */
final readonly class RecordCashOut
{
    public const string DISK = 'local';

    public function __construct(
        private CashRules $rules,
        private StaffApprovals $approvals,
        private StaffDirectory $staff,
    ) {}

    public function handle(CashSession $session, CashOutInput $input, int $by): CashOut
    {
        $reason = trim($input->reason);
        if ($input->amountMinor <= 0 || $input->amountMinor > 100_000_000) {
            throw SaleRefused::because('drawer_out_amount');
        }
        if (mb_strlen($reason) < 3) {
            throw SaleRefused::because('drawer_out_reason');
        }
        $approvedBy = null;
        if ($input->amountMinor > $this->rules->outCode($session->branch_id, $session->currency)->amountMinor) {
            $approvedBy = $this->approvals->allows($by, $session->branch_id, 'sales.cash_out') ? $by : $input->approvedBy;
            if ($approvedBy === null || ! $this->approvals->allows($approvedBy, $session->branch_id, 'sales.cash_out')) {
                throw SaleRefused::because('drawer_out_code');
            }
        }
        $jpeg = $input->photo !== null ? OutReceiptPhoto::jpeg($input->photo) : null;

        $out = DB::transaction(function () use ($session, $input, $reason, $approvedBy, $jpeg, $by): CashOut {
            $closed = CashClosing::query()->withoutGlobalScope('branch')->where('cash_session_id', $session->id)->exists();
            if ($closed) {
                throw SaleRefused::because('drawer_closed');
            }
            $path = null;
            if ($jpeg !== null) {
                $path = 'cash/outs/'.$session->public_id.'/'.Str::random(40).'.jpg';
                Storage::disk(self::DISK)->put($path, $jpeg);
            }

            return CashOut::query()->create([
                'cash_session_id' => $session->id,
                'branch_id' => $session->branch_id,
                'category' => $input->category,
                'category_label' => $input->categoryLabel !== null && ! $input->categoryLabel->isEmpty() ? $input->categoryLabel : null,
                'reason' => mb_substr($reason, 0, 200),
                'amount_minor' => $input->amountMinor,
                'currency' => $session->currency,
                'photo_path' => $path,
                'approved_by' => $approvedBy,
                'created_by' => $by,
            ]);
        });
        if ($approvedBy !== null) {
            $this->report($out, $approvedBy, $by);
        }
        CashOutRecorded::dispatch(
            $out->public_id, $out->branch_id, $out->category->value, $out->category_label->in(), $out->reason,
            $out->amount_minor, $out->currency, $out->photo_path !== null, $out->created_at, $by,
        );

        return $out;
    }

    /** Une sortie au-delà du seuil du code du gérant : la direction la voit. */
    private function report(CashOut $out, int $approvedBy, int $by): void
    {
        $locale = (string) config('app.locale');
        $names = $this->staff->names(array_values(array_unique([$by, $approvedBy])));
        CashOutLarge::dispatch(
            $out->branch_id,
            $names[$by] ?? '',
            $out->amount()->format($locale),
            $out->amount_minor,
            $out->categoryLabel($locale),
            $out->reason,
            $names[$approvedBy] ?? '',
            route('drawer.index', [], false),
            $by,
        );
    }
}
