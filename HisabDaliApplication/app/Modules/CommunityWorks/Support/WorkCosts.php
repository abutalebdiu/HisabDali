<?php

namespace App\Modules\CommunityWorks\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\Funds\Support\Funds;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\MosqueCosts\Support\Costs;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M50.04, M51.03 The short form of a cost on the page of a work: an ordinary
 * expense voucher (EX) through CategoryVouchers with the work as operation,
 * so the expense form, the ledger and this page all see the same cost. One
 * written here can be taken back here. Added by hand (batch 31).
 */
final class WorkCosts
{
    /** Headings of the expense form such a business gets when it first writes such a cost; the first one is proposed. */
    public const HEADS = [Works::BUILDING => ['5969', '5968'], Works::PROGRAM => ['5971', '5972']];

    /** Headings to choose from, the usual ones first. @return array<string, string> id => name */
    public static function headings(Business $business, string $type): array
    {
        $usual = array_map(fn (string $code) => (string) SystemAccounts::ensure($business, $code)->getKey(), self::HEADS[$type]);
        $all = Costs::headings();

        return array_replace(array_intersect_key(array_fill_keys($usual, ''), $all), $all);
    }

    /**
     * @param  array<string, mixed>  $data  paisa, day, heading_id, account_id (cash, bank ...), fund_id, words, party_id, form_key
     *
     * @throws CommunityException|VoucherException project, heading, party
     */
    public static function record(Business $business, CommunityWork $work, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $work, $data, $userId) {
            $no = fn (string $reason, string $field) => throw new CommunityException($reason, [], $field, 'community_works');
            // Locked like every step of the work, so nothing is written on one that is being cancelled.
            CommunityWork::query()->withoutGlobalScope('business')->whereKey($work->getKey())->lockForUpdate()->first();
            Works::takes($business, (string) $work->type, (string) $work->getKey()) || $no('project', 'form');
            array_key_exists((string) $data['heading_id'], self::headings($business, (string) $work->type)) || $no('heading', 'heading_id');
            $party = filled($data['party_id'] ?? null) ? (string) $data['party_id'] : null;
            $party === null || array_key_exists($party, Costs::suppliers($business)) || $no('party', 'party_id');

            return CategoryVouchers::record($business, 'expense', [
                'voucher_date' => $data['day'], 'party_id' => $party, 'operation_id' => (string) $work->getKey(), 'notes' => mb_substr(trim((string) ($data['words'] ?? '')), 0, 500), 'client_uuid' => $data['form_key'] ?? null, 'work_cost' => (string) $work->type,
                'lines' => [['account_id' => (string) $data['heading_id'], 'amount_paisa' => (int) $data['paisa'], 'description' => null]],
                'payments' => [['account_id' => (string) $data['account_id'], 'amount_paisa' => (int) $data['paisa']]],
            ] + (Funds::on($business) ? ['fund_id' => ($data['fund_id'] ?? null) ?: null] : []), $userId);
        });
    }

    /** Only what was written on the page of this work. @throws VoucherException */
    public static function undo(CommunityWork $work, Voucher $voucher, string $why, string $userId): Voucher
    {
        abort_unless(self::isOwn($voucher) && (string) $voucher->operation_id === (string) $work->getKey(), 404);
        VoucherAccess::assertMayTakeBack();

        return Vouchers::reverse($voucher, $why, $userId);
    }

    public static function isOwn(Voucher $voucher): bool
    {
        return $voucher->voucher_type === 'expense' && $voucher->metaValue('work_cost') !== null;
    }

    /** Every cost voucher of a work, the newest first. */
    public static function list(CommunityWork $work): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $work->business_id)->where('voucher_type', 'expense')->where('operation_id', $work->getKey())->with('lines.account');
    }
}
