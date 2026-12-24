<?php

namespace App\Modules\PressOutside\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\PressOutside\Models\PressOutsideBill;
use App\Modules\PressOutside\Models\PressOutsideBillRow;
use App\Modules\PressOutside\Models\PressOutsideRow;
use App\Modules\PressOutside\Models\PressOutsideWork;
use App\Modules\PressOutside\Support\Types\PressOutsideType;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M46.05 Bills of suppliers for work done outside; the only writer of
 * press_outside_bills and press_outside_bill_rows. One bill may take rows of
 * several papers of the same supplier; a row is billed once. The money is
 * the voucher press_outside (WO). What is owed is read from the ledger and
 * paid on the page of supplier payments (M11.02).
 *
 * Locks: the bills of the business, then the papers in the order of their
 * ids. Added by hand (batch 29).
 */
final class OutsideBills
{
    /** Rows of a supplier that stand and are not billed, the oldest first. @return Collection<int, PressOutsideRow> */
    public static function open(Business $business, string $partyId): Collection
    {
        return PressOutsideRow::query()->withoutGlobalScope('business')->where('press_outside_rows.business_id', $business->getKey())->join('press_outside_works as w', 'w.id', '=', 'press_outside_rows.work_id')
            ->where('w.party_id', $partyId)->where('w.state', '<>', PressOutsideWork::CANCELLED)->whereDoesntHave('billRow')->orderBy('w.no')->orderBy('press_outside_rows.line_no')->select('press_outside_rows.*')->with(['work', 'job', 'backs'])->get();
    }

    /**
     * @param  array<string, mixed>  $data  day, rows (row id => paisa), bill_no, paid_paisa, account_id, note, form_key
     *
     * @throws OutsideException|VoucherException
     */
    public static function write(Business $business, Party $party, array $data, string $userId): PressOutsideBill
    {
        return DB::transaction(function () use ($business, $party, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['press_outside_bills:'.$business->getKey()]);
            $all = fn () => PressOutsideBill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());

            if (filled($data['form_key'] ?? null) && ($old = $all()->where('form_key', $data['form_key'])->first()) !== null) {
                return $old;
            }

            (string) $data['day'] > PressSettings::today() && throw new OutsideException('day_ahead', [], 'day');
            $sums = array_filter(array_map(intval(...), $data['rows'] ?? []), fn (int $p) => $p !== 0);
            $sums === [] && throw new OutsideException('no_sum', [], 'rows');
            // Batch 30: a made up key is a row that is not there, not an error of the server.
            collect($sums)->every(fn (int $paisa, string|int $id) => Str::isUuid((string) $id)) || throw new OutsideException('row_gone', [], 'rows');
            $number = Outside::text($data['bill_no'] ?? null, 40);

            if ($number !== null && $all()->where('party_id', $party->getKey())->where('state', PressOutsideBill::DONE)->whereRaw('lower(bill_no) = ?', [mb_strtolower($number)])->exists()) {
                throw new OutsideException('bill_no_used', ['number' => $number], 'bill_no');
            }

            $rows = self::lockRows($business, array_keys($sums));

            foreach ($sums as $id => $paisa) {
                $row = $rows->get($id);
                $row !== null && (string) $row->work->party_id === (string) $party->getKey() && $row->work->stands() || throw new OutsideException('row_gone', [], 'rows');
                $row->billRow !== null && throw new OutsideException('billed', [], 'rows.'.$id);
                $paisa > 0 && $paisa <= 100000000000 || throw new OutsideException('price', [], 'rows.'.$id);
            }

            $total = array_sum($sums);
            $paid = (int) ($data['paid_paisa'] ?? 0);
            $paid < 0 || $paid > $total ? throw new OutsideException('paid_more', ['amount' => Money::show($total)], 'paid') : null;
            $paid > 0 && blank($data['account_id'] ?? null) && throw new OutsideException('account', [], 'account_id');

            StockAccounts::ensureBooks($business);
            $account = (string) SystemAccounts::ensure($business, PressOutsideType::COST)->getKey();
            $jobs = $rows->pluck('job_id')->unique();
            $lines = [];

            foreach ($sums as $id => $paisa) {
                $row = $rows->get($id);
                $lines[] = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account, 'side' => 'debit', 'amount_paisa' => $paisa, 'description' => mb_substr(implode(', ', array_filter([$row->what, $row->job?->name])), 0, 200), 'meta' => array_filter(['job_id' => $row->job_id === null ? null : (string) $row->job_id])];
            }

            $paid > 0 && $lines[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => (string) $data['account_id'], 'amount_paisa' => $paid];
            $bill = (new PressOutsideBill)->forceFill([
                'business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'bill_no' => $number, 'day' => $data['day'], 'total_paisa' => $total, 'paid_paisa' => $paid, 'note' => Outside::text($data['note'] ?? null, 200),
                'state' => PressOutsideBill::DONE, 'form_key' => $data['form_key'] ?? null, 'created_by' => $userId,
            ]);
            $bill->save();
            $voucher = Vouchers::create($business, 'press_outside', [
                'voucher_date' => (string) $data['day'], 'party_id' => (string) $party->getKey(), 'operation_id' => $jobs->count() === 1 && $jobs->first() !== null ? (string) $jobs->first() : null, 'meta' => ['press_outside_bill_id' => (string) $bill->getKey()],
                'notes' => mb_substr(implode(', ', array_filter([$number === null ? null : __('press_outside.bill_words', ['number' => $number], 'bn'), $bill->note])), 0, 200) ?: null,
            ], $lines, $userId);
            $bill->forceFill(['voucher_id' => $voucher->getKey()])->save();

            foreach ($sums as $id => $paisa) {
                (new PressOutsideBillRow)->forceFill(['business_id' => $business->getKey(), 'bill_id' => $bill->getKey(), 'row_id' => $id, 'amount_paisa' => $paisa, 'live' => true])->save();
            }

            Audit::record('service.press.outside.billed', $voucher, summary: __('press_outside.audit.billed', ['number' => $voucher->number, 'party' => $party->name, 'n' => Display::number(count($sums))], 'bn'), business: $business);

            return $bill->setRelation('voucher', $voucher)->setRelation('party', $party);
        });
    }

    /** The bill was wrong: its rows wait for a bill again. @throws OutsideException bill_undone */
    public static function undo(PressOutsideBill $given, string $reason, string $userId): PressOutsideBill
    {
        return DB::transaction(function () use ($given, $reason, $userId) {
            $bill = self::lock($given);
            $bill->isDone() || throw new OutsideException('bill_undone', [], 'reason');
            // First the mark: then OutsideKeeper has nothing left to do.
            self::cross($bill, $reason);
            $bill->voucher !== null && $bill->voucher->isPosted() && Vouchers::reverse($bill->voucher, $reason, $userId);

            return $given->setRawAttributes($bill->getAttributes(), true);
        });
    }

    /** The voucher was reversed on the general page: its bill follows. */
    public static function voucherGone(Voucher $voucher): void
    {
        $bill = PressOutsideBill::query()->withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->where('state', PressOutsideBill::DONE)->first();
        $bill && self::cross($bill, (string) $voucher->reversal_reason);
    }

    public static function lock(PressOutsideBill $bill): PressOutsideBill
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['press_outside_bills:'.$bill->business_id]);

        return PressOutsideBill::query()->withoutGlobalScope('business')->whereKey($bill->getKey())->lockForUpdate()->firstOrFail()->load('voucher');
    }

    /** @param list<string> $ids @return Collection<string, PressOutsideRow> by id, their papers locked */
    private static function lockRows(Business $business, array $ids): Collection
    {
        $rows = fn () => PressOutsideRow::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($ids);
        PressOutsideWork::query()->withoutGlobalScope('business')->whereIn('id', $rows()->select('work_id'))->orderBy('id')->lockForUpdate()->get(['id']);

        return $rows()->with(['work', 'job', 'billRow'])->get()->keyBy(fn (PressOutsideRow $r) => (string) $r->getKey());
    }

    private static function cross(PressOutsideBill $bill, string $reason): void
    {
        $bill->forceFill(['state' => PressOutsideBill::UNDONE, 'undo_reason' => mb_substr($reason, 0, 250)])->save();
        PressOutsideBillRow::query()->withoutGlobalScope('business')->where('bill_id', $bill->getKey())->where('live', true)->update(['live' => false, 'updated_at' => now()]);
        Audit::record('service.press.outside.bill_undone', $bill, summary: __('press_outside.audit.bill_undone', ['number' => $bill->auditLabel(), 'reason' => $reason], 'bn'), business: (string) $bill->business_id);
    }
}
