<?php

namespace App\Modules\BrickDadons\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BrickDadons\Models\BrickDadon;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\Parties\Models\Party;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M72.03 What was given ahead, taken off out of wages, given back and let
 * off, and what is left: always read from the ledger (1120 with the
 * operation of the loan), never stored. Reads only. Added by hand (batch 42).
 */
final class DadonBook
{
    public const ZERO = ['given' => 0, 'off' => 0, 'back' => 0, 'let' => 0, 'left' => 0];

    /** The voucher that says which column a line belongs to; everything else that takes money off a loan is money that came back. */
    private const COLUMNS = ['loan_given' => 'given', 'opening_balance' => 'given', 'brick_dadon_off' => 'off', 'loan_let_off' => 'let'];

    /**
     * Money given ahead that stands (one written by mistake and taken back is
     * gone), the oldest first, each with its figures.
     *
     * @return Collection<int, array{dadon: BrickDadon, given: int, off: int, back: int, let: int, left: int}>
     */
    public static function rows(Business $business, ?string $operationId = null, ?string $partyId = null, bool $lock = false): Collection
    {
        $rows = BrickDadon::query()->withoutGlobalScope('business')->where('brick_dadons.business_id', $business->getKey())->when($operationId !== null, fn ($q) => $q->where('brick_dadons.operation_id', $operationId))->when($partyId !== null, fn ($q) => $q->where('brick_dadons.party_id', $partyId))
            ->with(['loan.firstVoucher', 'party', 'season'])->get()->filter(fn (BrickDadon $d) => $d->stands());

        if ($lock && $rows->isNotEmpty()) {
            DB::table('loans')->whereIn('id', $rows->pluck('loan_id')->sort()->values())->orderBy('id')->lockForUpdate()->get(['id']);
        }

        $sums = self::sums($business, $rows->map(fn (BrickDadon $d) => (string) $d->loan->operation_id)->values()->all());

        return $rows->sortBy(fn (BrickDadon $d) => $d->loan->started_on->toDateString().$d->created_at?->format('YmdHisu').$d->loan->code)->values()->map(fn (BrickDadon $d) => ['dadon' => $d] + ($sums[(string) $d->loan->operation_id] ?? self::ZERO));
    }

    /**
     * Those rows by person, the one with the most left first.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<string, array{party: Party, contract: bool, rows: Collection<int, array<string, mixed>>, given: int, off: int, back: int, let: int, left: int}>
     */
    public static function people(Collection $rows): Collection
    {
        return $rows->groupBy(fn (array $r) => (string) $r['dadon']->party_id)->map(fn (Collection $some) => ['party' => $some->first()['dadon']->party, 'contract' => (bool) $some->last()['dadon']->contract, 'rows' => $some->values()] + self::total($some))
            ->sortBy([['left', 'desc'], [fn (array $a, array $b) => strcmp((string) $a['party']->name, (string) $b['party']->name)]]);
    }

    /** @param Collection<array-key, array<string, mixed>> $rows @return array{given: int, off: int, back: int, let: int, left: int} */
    public static function total(Collection $rows): array
    {
        return ['given' => (int) $rows->sum('given'), 'off' => (int) $rows->sum('off'), 'back' => (int) $rows->sum('back'), 'let' => (int) $rows->sum('let'), 'left' => (int) $rows->sum('left')];
    }

    /**
     * What somebody earned at the kiln since the first day of a season, what
     * he got of it, and what is owed to him now. before + earned - got - off
     * - elsewhere = owed.
     *
     * @return array{from: string, before: int, earned: int, got: int, off: int, elsewhere: int, owed: int, open: int, unrated: int}
     */
    public static function wages(Business $business, string $partyId, BrickSeason $season): array
    {
        [$id, $from, $trade] = [(string) $business->getKey(), $season->starts_on->toDateString(), Trades::get(Trades::BRICK)];
        $row = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $id)->where('l.party_id', $partyId)->whereIn('a.code', [WageBook::OWED, WageBook::OWED_CONTRACT])->whereIn('v.voucher_type', WageBook::types(Trades::BRICK))
            ->selectRaw('coalesce(sum(l.credit - l.debit) filter (where v.voucher_date < ?), 0) as before', [$from])
            ->selectRaw('coalesce(sum(l.credit - l.debit) filter (where v.voucher_date >= ? and v.voucher_type = ?), 0) as earned', [$from, $trade['wage']])
            ->selectRaw('coalesce(sum(l.debit - l.credit) filter (where v.voucher_date >= ? and v.voucher_type = ?), 0) as got', [$from, $trade['pay']])
            ->selectRaw('coalesce(sum(l.debit - l.credit) filter (where v.voucher_date >= ? and v.voucher_type = ?), 0) as off', [$from, 'brick_dadon_off'])->first();
        $open = WorkEntry::query()->withoutGlobalScope('business')->where('business_id', $id)->where('trade', Trades::BRICK)->where('party_id', $partyId)->standing()->whereNull('run_id')
            ->selectRaw('coalesce(sum(amount_paisa), 0) as paisa, count(*) filter (where amount_paisa is null) as unrated')->first();

        return ['from' => $from, 'before' => (int) $row->before, 'earned' => (int) $row->earned, 'got' => (int) $row->got, 'off' => (int) $row->off, 'elsewhere' => WageBook::elsewhere($id, Trades::BRICK, $partyId), 'owed' => WageBook::owedTo($id, Trades::BRICK, $partyId), 'open' => (int) $open->paisa, 'unrated' => (int) $open->unrated];
    }

    /** Did these vouchers happen, with their day and sum? For the history of a person: money given, taken off, back, let off. @param list<string> $loanOperations @return Collection<int, object> */
    public static function history(Business $business, array $loanOperations): Collection
    {
        return DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('vouchers as v', 'v.id', '=', 'e.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $business->getKey())->whereIn('l.operation_id', $loanOperations)->where('a.code', DadonOffType::LENT)->where('v.status', Voucher::POSTED)
            ->groupBy('v.id', 'v.number', 'v.voucher_type', 'v.voucher_date', 'v.created_at')->orderBy('v.voucher_date')->orderBy('v.created_at')
            ->selectRaw('v.id::text as id, v.number, v.voucher_type as type, v.voucher_date as day, sum(l.debit - l.credit) as paisa')->get()
            ->map(fn (object $r) => (object) ['id' => $r->id, 'number' => $r->number, 'type' => $r->type, 'column' => self::column($r->type), 'day' => CarbonImmutable::parse($r->day), 'paisa' => (int) $r->paisa]);
    }

    /** given, off, back or let: which column a voucher on such a loan belongs to. */
    public static function column(?string $voucherType): string
    {
        return self::COLUMNS[$voucherType] ?? 'back';
    }

    /** By the operation of the loan. @param list<string> $operations @return array<string, array{given: int, off: int, back: int, let: int, left: int}> */
    private static function sums(Business $business, array $operations): array
    {
        if ($operations === []) {
            return [];
        }

        $out = [];

        foreach (DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.business_id', $business->getKey())->whereIn('l.operation_id', $operations)->where('a.code', DadonOffType::LENT)->groupBy('l.operation_id', 'v.voucher_type')
            ->selectRaw('l.operation_id::text as op, v.voucher_type as type, sum(l.debit - l.credit) as paisa')->get() as $r) {
            $column = self::column($r->type);
            $out[$r->op] ??= self::ZERO;
            $out[$r->op][$column] += $column === 'given' ? (int) $r->paisa : -(int) $r->paisa;
            $out[$r->op]['left'] += (int) $r->paisa;
        }

        return $out;
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
