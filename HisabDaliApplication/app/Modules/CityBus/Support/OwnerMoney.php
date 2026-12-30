<?php

namespace App\Modules\CityBus\Support;

use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\CityBus\Models\BusOwner;
use App\Modules\CityBus\Models\BusShare;
use App\Modules\CityBus\Models\BusSharePart;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M40.03 What the other owners of buses are owed (2150 by party, always from
 * the ledger), money given to them, and the statement of one. Added by hand
 * (batch 26).
 */
final class OwnerMoney
{
    public const STATEMENT = 'transport.city_bus.owner_book';

    /** @param list<string> $partyIds @return array<string, int> paisa, every id has a value */
    public static function owed(string $businessId, array $partyIds): array
    {
        $partyIds = array_values(array_unique($partyIds));

        return $partyIds === [] ? [] : self::lines($businessId)->whereIn('l.party_id', $partyIds)->groupBy('l.party_id')->selectRaw('l.party_id, COALESCE(SUM(l.credit), 0) - COALESCE(SUM(l.debit), 0) AS net')
            ->pluck('net', 'party_id')->map(fn ($v) => (int) $v)->all() + array_fill_keys($partyIds, 0);
    }

    /** Everybody who has or had a share, with what he is owed. @return Collection<int, object{party: Party, owed: int}> */
    public static function all(string $businessId): Collection
    {
        $ids = BusOwner::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereNotNull('party_id')->distinct()->pluck('party_id')
            ->merge(BusSharePart::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereNotNull('party_id')->distinct()->pluck('party_id'))->map(fn ($id) => (string) $id)->unique()->values()->all();
        $owed = self::owed($businessId, $ids);

        return Party::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereIn('id', $ids)->orderBy('name')->get()->map(fn (Party $p) => (object) ['party' => $p, 'owed' => $owed[(string) $p->getKey()]]);
    }

    public static function isOwner(string $businessId, string $partyId): bool
    {
        return BusOwner::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('party_id', $partyId)->exists()
            || BusSharePart::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('party_id', $partyId)->exists();
    }

    /**
     * Money given to an owner, all of it or a part, never more than is owed.
     *
     * @param  array{amount: int, account_id: string, day: string, note: ?string, key: string}  $data
     *
     * @throws BusException owner, form, nothing_owed, pay_more, future; and those of Vouchers and Posting
     */
    public static function pay(Business $business, Party $party, array $data, string $userId): Voucher
    {
        if (! Str::isUuid($data['key']) || $data['amount'] <= 0) {
            throw BusException::share('form', [], 'amount');
        }

        return DB::transaction(function () use ($business, $party, $data, $userId) {
            BooksLock::take((string) $business->getKey());
            // One payment to an owner at a time.
            $row = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($party->getKey())->lockForUpdate()->first();
            $id = (string) $business->getKey();

            if ($row === null || ! self::isOwner($id, (string) $row->getKey())) {
                throw BusException::share('owner', [], 'amount');
            }

            $again = Voucher::query()->withoutGlobalScope('business')->where('business_id', $id)->where('client_uuid', strtolower($data['key']))->first();

            if ($again !== null) {
                return $again;
            }
            if ($data['day'] > BusSettings::today()) {
                throw BusException::share('future', [], 'day');
            }

            $owed = self::owed($id, [(string) $row->getKey()])[(string) $row->getKey()];

            if ($data['amount'] > $owed) {
                throw BusException::share($owed <= 0 ? 'nothing_owed' : 'pay_more', ['amount' => Money::show(max(0, $owed))], 'amount');
            }

            return Vouchers::create($business, 'bus_owner_pay', ['voucher_date' => $data['day'], 'party_id' => (string) $row->getKey(), 'notes' => $data['note'], 'client_uuid' => strtolower($data['key'])],
                [['line_kind' => 'payment', 'account_id' => $data['account_id'], 'amount_paisa' => $data['amount']]], $userId);
        });
    }

    /** @throws BusException not_ours; and those of Vouchers */
    public static function takeBack(Party $party, Voucher $voucher, string $reason, string $userId): void
    {
        if ($voucher->voucher_type !== 'bus_owner_pay' || (string) $voucher->party_id !== (string) $party->getKey() || (string) $voucher->business_id !== (string) $party->business_id) {
            throw BusException::share('not_ours', [], 'reason');
        }

        Vouchers::reverse($voucher, $reason, $userId);
    }

    /**
     * The account of one owner; what was taken back by the last day is left out.
     *
     * @return array{from: string, to: string, opening: int, closing: int, got: int, paid: int, rows: list<array{day: string, type: string, what: string, number: string, voucher_id: string, share_id: ?string, up: int, down: int, running: int}>}
     */
    public static function statement(Business $business, Party $party, string $from, string $to): array
    {
        $id = (string) $business->getKey();
        $who = (string) $party->getKey();
        $opening = (int) self::lines($id)->where('l.party_id', $who)->where('l.entry_date', '<', $from)->selectRaw('COALESCE(SUM(l.credit), 0) - COALESCE(SUM(l.debit), 0) AS net')->value('net');
        $rows = self::lines($id)->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')->where('l.party_id', $who)->whereBetween('l.entry_date', [$from, $to])
            // A pair that cancels itself inside the time is not shown.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id')->whereBetween('r.entry_date', [$from, $to]))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as o')->whereColumn('o.id', 'e.reverses_entry_id')->whereBetween('o.entry_date', [$from, $to]))
            ->groupBy('e.id', 'e.entry_date', 'e.posted_at', 'e.reverses_entry_id', 'v.id', 'v.voucher_type', 'v.number', 'v.notes')->orderBy('e.entry_date')->orderBy('e.posted_at')->orderBy('e.id')
            ->selectRaw('e.entry_date as day, e.reverses_entry_id as back, v.id as voucher_id, v.voucher_type as type, v.number, v.notes, SUM(l.credit) as up, SUM(l.debit) as down')->get();
        $shares = BusShare::query()->withoutGlobalScope('business')->whereIn('voucher_id', $rows->pluck('voucher_id')->filter()->all())->with('asset')->get()->keyBy(fn (BusShare $s) => (string) $s->voucher_id);
        $running = $opening;
        $out = ['from' => $from, 'to' => $to, 'opening' => $opening, 'closing' => 0, 'got' => 0, 'paid' => 0, 'rows' => []];

        foreach ($rows as $r) {
            $share = $shares->get((string) $r->voucher_id);
            $running += (int) $r->up - (int) $r->down;
            $out['got'] += (int) $r->up;
            $out['paid'] += (int) $r->down;
            $out['rows'][] = ['day' => substr((string) $r->day, 0, 10), 'type' => (string) $r->type, 'what' => ($r->back !== null ? __('bus_shares.taken_back').': ' : '').($share !== null ? $share->auditLabel() : Vouchers::label((string) $r->type).(blank($r->notes) ? '' : ': '.$r->notes)),
                'number' => (string) $r->number, 'voucher_id' => (string) $r->voucher_id, 'share_id' => $share === null ? null : (string) $share->getKey(), 'up' => (int) $r->up, 'down' => (int) $r->down, 'running' => $running];
        }

        $out['closing'] = $running;

        return $out;
    }

    /** @param array<string, mixed> $book of statement() */
    public static function export(Business $business, User $user, Party $party, array $book, string $format): Response
    {
        $c = fn (string $key, bool $money = false) => ['key' => $key, 'label' => (string) __('bus_shares.cols.'.$key), 'money' => $money, 'align' => $money ? 'right' : 'left'];
        $rows = [['day' => Fmt::date($book['from']), 'what' => __('bus_shares.opening'), 'running' => Money::signed($book['opening'])]];

        foreach ($book['rows'] as $r) {
            $rows[] = ['day' => Fmt::date($r['day']), 'what' => $r['what'], 'number' => Display::digits($r['number']), 'up' => $r['up'] ? Money::signed($r['up']) : '', 'down' => $r['down'] ? Money::signed($r['down']) : '', 'running' => Money::signed($r['running'])];
        }

        return ReportExport::respond($business, $user, ReportRegistry::find(self::STATEMENT), ReportPeriod::make('custom', $book['from'], $book['to']), [$c('day'), $c('what'), $c('number'), $c('up', true), $c('down', true), $c('running', true)], $rows,
            ['what' => __('bus_shares.closing'), 'up' => Money::signed($book['got']), 'down' => Money::signed($book['paid']), 'running' => Money::signed($book['closing'])], $format, true, [(string) __('bus_shares.owner') => (string) $party->name]);
    }

    private static function lines(string $businessId): Builder
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->where('a.code', BusSettings::OWED);
    }
}
