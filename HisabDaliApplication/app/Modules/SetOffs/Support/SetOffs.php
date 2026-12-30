<?php

namespace App\Modules\SetOffs\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Loans\Models\Loan;
use App\Modules\Loans\Support\Loans;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseDues;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\Vouchers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M57.06, M13.05 What a person owes for goods sold to them, set off against
 * what the business owes the same person: goods bought on credit first, then
 * dadon. One voucher party_set_off; no money moves and nothing is stored
 * beside it, so all sums come from the ledger.
 *
 *  - No side can go below zero, neither on the day it is written for nor now.
 *  - Lock order: the person, then the loans by id, then the books. The same
 *    when it is taken back (SetOffKeeper), from whatever page.
 *  - meta.allocations tells which purchases and which sales it closes, as a
 *    supplier payment and a collection do.
 *
 * Added by hand (batch 35).
 */
final class SetOffs
{
    public const TYPE = 'party_set_off';

    /** Dadon on one paper: the voucher holds 20 payment lines, one is for goods. */
    public const LOANS_MAX = 19;

    /**
     * What stands open on each side, the oldest dadon first.
     *
     * @return array{owed: int, goods: int, loans: list<array{operation_id: string, label: string, left: int}>} paisa: owed = they owe us, goods = we owe them for goods
     */
    public static function open(Business $b, string $partyId, ?string $day = null): array
    {
        $now = self::net($b, $partyId, null);
        $past = $day !== null && $day < self::today();
        $then = $past ? self::net($b, $partyId, $day) : $now;
        $loans = Loan::withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $partyId)->where('loan_kind', 'dadan_taken')->active()
            ->orderBy('started_on')->orderBy('created_at')->get();
        $left = Loans::balances($loans);
        $rows = [];

        foreach ($loans as $loan) {
            $sum = (int) ($left[$loan->getKey()] ?? 0);
            // Also when the other two stood the same: a dadon taken later was not there yet on that day.
            $sum = $past ? min($sum, Loans::balance($loan, $day)) : $sum;

            if ($sum > 0) {
                $rows[] = ['operation_id' => (string) $loan->operation_id, 'label' => $loan->code.' · '.$loan->name, 'left' => $sum];
            }
        }

        return ['owed' => max(0, min($now['1100'], $then['1100'])), 'goods' => max(0, min(-$now['2010'], -$then['2010'])), 'loans' => $rows];
    }

    /**
     * Goods first, then the oldest dadon, until what they owe is used up.
     *
     * @param  array{owed: int, goods: int, loans: list<array{operation_id: string, label: string, left: int}>}  $open
     * @return array{goods: int, loans: array<string, int>, total: int}
     */
    public static function proposal(array $open): array
    {
        $rest = $open['owed'];
        $goods = min($rest, $open['goods']);
        $rest -= $goods;
        $loans = [];

        foreach (array_slice($open['loans'], 0, self::LOANS_MAX) as $loan) {
            $loans[$loan['operation_id']] = min($rest, $loan['left']);
            $rest -= $loans[$loan['operation_id']];
        }

        return ['goods' => $goods, 'loans' => $loans, 'total' => $goods + array_sum($loans)];
    }

    /** Is there something on both sides? @param array{owed: int, goods: int, loans: list<array<string, mixed>>} $open */
    public static function possible(array $open): bool
    {
        return $open['owed'] > 0 && ($open['goods'] > 0 || $open['loans'] !== []);
    }

    /**
     * $data: form_key, done_on, goods_paisa, loans [operation_id => paisa], note; hotel_agent (kept in the paper, HotelAgents\Support\AgentMoney).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SetOffException and those of Vouchers
     */
    public static function write(Business $b, string $partyId, array $data, ?string $userId): Voucher
    {
        $goods = max(0, (int) ($data['goods_paisa'] ?? 0));
        $loans = array_filter(array_map('intval', (array) ($data['loans'] ?? [])), fn (int $p) => $p > 0);
        $total = $goods + array_sum($loans);
        $day = (string) $data['done_on'];

        return DB::transaction(function () use ($b, $partyId, $data, $userId, $goods, $loans, $total, $day) {
            self::hold((string) $b->getKey(), $partyId, array_map('strval', array_keys($loans)));
            $again = Voucher::withoutGlobalScope('business')->where('business_id', $b->getKey())->where('client_uuid', strtolower((string) $data['form_key']))->first();

            if ($again !== null) {
                return $again;
            }
            if ($total <= 0) {
                throw new SetOffException('nothing');
            }

            $open = self::open($b, $partyId, $day);

            if ($total > $open['owed']) {
                throw new SetOffException('over_owed', ['left' => Money::show($open['owed'])]);
            }
            if ($goods > $open['goods']) {
                throw new SetOffException('over_goods', ['left' => Money::show($open['goods'])]);
            }

            $left = array_column($open['loans'], null, 'operation_id');
            $lines = [['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::account($b, PartySetOffType::OWED), 'amount_paisa' => $total, 'side' => 'credit', 'party_id' => $partyId]];

            if ($goods > 0) {
                $lines[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => self::account($b, '2010'), 'amount_paisa' => $goods, 'party_id' => $partyId, 'description' => __('set_offs.lines.goods', [], 'bn')];
            }

            foreach ($loans as $operation => $paisa) {
                $loan = $left[$operation] ?? throw new SetOffException('loan', [], 'loans.'.$operation);

                if ($paisa > $loan['left']) {
                    throw new SetOffException('over_loan', ['name' => $loan['label'], 'left' => Money::show($loan['left'])], 'loans.'.$operation);
                }

                $lines[] = ['line_kind' => VoucherLine::PAYMENT, 'account_id' => self::account($b, '2110'), 'amount_paisa' => $paisa, 'party_id' => $partyId, 'operation_id' => $operation, 'description' => mb_substr($loan['label'], 0, 200)];
            }

            $voucher = Vouchers::create($b, self::TYPE, [
                'voucher_date' => $day, 'party_id' => $partyId, 'client_uuid' => $data['form_key'], 'notes' => ($data['note'] ?? null) ?: null,
                'meta' => array_filter([
                    'allocations' => [...PurchaseDues::allocate($goods, PurchaseDues::openPurchases((string) $b->getKey(), $partyId)), ...SalesBook::allocate((string) $b->getKey(), $partyId, $total)],
                    // As it stood before, for the paper of it.
                    'before' => ['owed' => $open['owed'], 'goods' => $open['goods'], 'loans' => array_column($open['loans'], 'left', 'operation_id')],
                    // Batch 41 (M69.05): which stays of an online agent it is for.
                    'hotel_agent' => $data['hotel_agent'] ?? null,
                ]),
            ], $lines, $userId);

            foreach (array_keys($loans) as $operation) {
                Loans::refreshForOperation((string) $operation);
            }

            return $voucher;
        }, 3); // a payment or sale of the same person at the same moment: try again
    }

    /** Taken back with a reason; SetOffKeeper opens the dadon again. */
    public static function undo(Voucher $voucher, string $reason, ?string $userId): Voucher
    {
        abort_unless($voucher->voucher_type === self::TYPE, 404);

        return Vouchers::reverse($voucher, $reason, $userId);
    }

    /** Hold the business as every voucher does (batch 47), the person, then the loans in one order. Inside a transaction. @param list<string> $operations */
    public static function hold(string $businessId, string $partyId, array $operations): void
    {
        BooksLock::take($businessId);
        $there = Party::withoutGlobalScope('business')->where('business_id', $businessId)->whereKey($partyId)->lockForUpdate()->exists();
        $there || throw new SetOffException('party', [], 'party');
        $operations === [] || Loan::withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('operation_id', $operations)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    /** The dadon a set-off voucher has on its lines. @return list<string> */
    public static function operationsOf(Voucher $voucher): array
    {
        return VoucherLine::withoutGlobalScope('business')->where('voucher_id', $voucher->getKey())->whereNotNull('operation_id')->distinct()->orderBy('operation_id')->pluck('operation_id')->map(fn ($id) => (string) $id)->all();
    }

    /** Set-offs of one person, the latest first. @return Collection<int, Voucher> */
    public static function of(Business $b, string $partyId, int $most = 10): Collection
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', self::TYPE)->where('party_id', $partyId)->orderByDesc('voucher_date')->orderByDesc('created_at')->limit($most)->get();
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** Debit minus credit of the person on 1100 and 2010, up to a day. @return array<string, int> */
    private static function net(Business $b, string $partyId, ?string $day): array
    {
        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->getKey())->where('l.party_id', $partyId)->whereIn('a.code', [PartySetOffType::OWED, '2010'])
            ->when($day !== null, fn ($q) => $q->where('l.entry_date', '<=', $day))->groupBy('a.code')->selectRaw('a.code as code, coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as net')->pluck('net', 'code');

        return [PartySetOffType::OWED => (int) ($rows[PartySetOffType::OWED] ?? 0), '2010' => (int) ($rows['2010'] ?? 0)];
    }

    private static function account(Business $b, string $code): string
    {
        return (string) SystemAccounts::ensure($b, $code)->getKey();
    }
}
