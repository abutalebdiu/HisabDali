<?php

namespace App\Modules\FeedDealers\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FeedDealers\Models\FeedDealer;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M57.06 The only writer of feed_dealers, and what stands between the farm
 * and a dealer: goods on credit (2010), dadon (2110) and what he owes for
 * birds (1100). All three come out of the ledger each time; nothing is
 * stored here. Who may not see loans sees no dadon (seesLoans).
 *
 * Added by hand (batch 35).
 */
final class Dealers
{
    /** account => name in account(). */
    private const PARTS = ['2010' => 'goods', '2110' => 'dadon', '1100' => 'owes_us'];

    private const LOAN_TYPES = ['loan_received', 'loan_repayment', 'loan_given', 'loan_collected'];

    /**
     * For the forms of the farm: party id => "করিম ফিড (দেবো ৳৫০,০০০)", with what is owed for who may see dealers.
     *
     * @return array<string, string>
     */
    public static function options(Business $b): array
    {
        $dealers = self::all($b);
        $sums = Access::allows('agri.livestock.dealer.view') ? self::accounts($b, $dealers->pluck('party_id')->all()) : [];

        return $dealers->mapWithKeys(function (FeedDealer $d) use ($sums) {
            $left = self::shown($sums[(string) $d->party_id] ?? null)['left'];

            return [(string) $d->party_id => $d->party->name.($left === 0 ? '' : ' ('.__($left > 0 ? 'feed_dealers.option.we' : 'feed_dealers.option.they', ['sum' => Money::show(abs($left))]).')')];
        })->all();
    }

    /** @return array{goods: int, dadon: int, owes_us: int, left: int} paisa: we owe for goods, we owe of dadon, they owe us; left = we owe in the end (below zero: they do) */
    public static function account(Business $b, string $partyId): array
    {
        return self::accounts($b, [$partyId])[$partyId];
    }

    /**
     * The same for many in one query.
     *
     * @param  list<string>  $partyIds
     * @return array<string, array{goods: int, dadon: int, owes_us: int, left: int}>
     */
    public static function accounts(Business $b, array $partyIds): array
    {
        $out = array_fill_keys(array_map('strval', $partyIds), ['goods' => 0, 'dadon' => 0, 'owes_us' => 0, 'left' => 0]);

        if ($out === []) {
            return [];
        }

        $rows = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $b->getKey())->whereIn('l.party_id', array_keys($out))->whereIn('a.code', array_map('strval', array_keys(self::PARTS)))
            ->groupBy('l.party_id', 'a.code')->selectRaw('l.party_id, a.code, coalesce(sum(l.debit), 0) - coalesce(sum(l.credit), 0) as net')->get();

        foreach ($rows as $row) {
            $part = self::PARTS[$row->code];
            $out[(string) $row->party_id][$part] = $part === 'owes_us' ? (int) $row->net : -(int) $row->net;
        }

        return array_map(fn (array $s) => ['left' => $s['goods'] + $s['dadon'] - $s['owes_us']] + $s, $out);
    }

    /** As this person may see it: without loan.view no dadon, and the rest adds up without it. @param array<string, int>|null $sums @return array{goods: int, dadon: ?int, owes_us: int, left: int} */
    public static function shown(?array $sums): array
    {
        $sums ??= ['goods' => 0, 'dadon' => 0, 'owes_us' => 0, 'left' => 0];

        return self::seesLoans() ? $sums : ['dadon' => null, 'left' => $sums['goods'] - $sums['owes_us']] + $sums;
    }

    public static function seesLoans(): bool
    {
        return Access::allows('core.ledger.loan.view');
    }

    /** With party, by name. @return Collection<int, FeedDealer> */
    public static function all(Business $b): Collection
    {
        return FeedDealer::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->with('party')->get()->sortBy(fn (FeedDealer $d) => mb_strtolower((string) $d->party->name))->values();
    }

    /** One dealer by the person, or 404. */
    public static function find(Business $b, string $partyId): FeedDealer
    {
        \Illuminate\Support\Str::isUuid($partyId) || abort(404);

        return FeedDealer::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $partyId)->with('party')->first() ?? abort(404);
    }

    /**
     * $data: party_id or party_name, terms, takes_birds, credit_limit_paisa, note.
     * One who is on the list already stays as he is.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws DealerException party, already
     */
    public static function add(Business $b, array $data, ?string $userId): FeedDealer
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();
            $party = self::party($b, $data);

            if (FeedDealer::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('party_id', $party->getKey())->exists()) {
                throw new DealerException('already', ['name' => $party->name], 'party_id');
            }

            $dealer = new FeedDealer;
            $dealer->forceFill(['business_id' => $b->getKey(), 'party_id' => $party->getKey(), 'created_by' => $userId] + self::words($data))->save();
            $dealer->setRelation('party', $party);
            Suppliers::hasRole($party) || $party->roles()->create(['role_key' => Suppliers::ROLE]);
            Audit::record('agri.livestock.dealer.created', $dealer, summary: (string) __('feed_dealers.audit.created', ['name' => $party->name], 'bn'), meta: ['takes_birds' => $dealer->takes_birds], business: $b);

            return $dealer;
        });
    }

    /** @param array<string, mixed> $data */
    public static function change(FeedDealer $dealer, array $data): void
    {
        $dealer->forceFill(self::words($data));
        $changed = array_keys($dealer->getDirty());
        $dealer->save();
        // Which of the terms changed, not the words themselves.
        $changed === [] || Audit::record('agri.livestock.dealer.updated', $dealer, summary: (string) __('feed_dealers.audit.updated', ['name' => $dealer->party->name], 'bn'), meta: ['fields' => $changed], business: (string) $dealer->business_id);
    }

    /** Off the list; the person and the books stay. */
    public static function remove(FeedDealer $dealer): void
    {
        $dealer->delete();
        Audit::record('agri.livestock.dealer.deleted', $dealer, summary: (string) __('feed_dealers.audit.deleted', ['name' => $dealer->party->name], 'bn'), business: (string) $dealer->business_id);
    }

    /**
     * Everything with him in one order of days, the oldest first: what was
     * bought, paid, borrowed, paid back, sold to him and set off. The change
     * of each account and what is left after it. What was taken back is left
     * out; a purchase paid at once stands with no change.
     *
     * @return list<array{day: string, type: string, what: string, said: string, flocks: array<string, string>, voucher_id: ?string, number: ?string, link: bool, sum: int, goods: int, dadon: int, owes_us: int, left: int}>
     */
    public static function statement(Business $b, string $partyId): array
    {
        $loans = self::seesLoans();
        $lines = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')
            ->where('l.business_id', $b->getKey())->where('l.party_id', $partyId)->whereIn('a.code', array_map('strval', array_keys($loans ? self::PARTS : array_diff(self::PARTS, ['dadon']))))
            ->whereNull('e.reverses_entry_id')->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ledger_entries as r')->whereColumn('r.reverses_entry_id', 'e.id'))
            ->groupBy('l.entry_id', 'l.entry_date', 'e.voucher_id', 'e.posted_at', 'a.code')->selectRaw('l.entry_id, l.entry_date, e.voucher_id, e.posted_at, a.code, sum(l.debit) - sum(l.credit) as net')->get();
        // Paid at once: no line of the person, but it was bought from or sold to him.
        $vouchers = Voucher::withoutGlobalScope('business')->where('business_id', $b->getKey())->where(fn ($q) => $q->where(fn ($w) => $w->where('party_id', $partyId)->where('status', Voucher::POSTED))->orWhereIn('id', $lines->pluck('voucher_id')->filter()->unique()))->get()->keyBy('id');
        $rows = [];

        foreach ($lines as $l) {
            $key = $l->entry_id;
            $rows[$key] ??= ['day' => substr((string) $l->entry_date, 0, 10), 'at' => (string) $l->posted_at, 'voucher_id' => $l->voucher_id, 'goods' => 0, 'dadon' => 0, 'owes_us' => 0];
            $part = self::PARTS[$l->code];
            $rows[$key][$part] += $part === 'owes_us' ? (int) $l->net : -(int) $l->net;
        }

        foreach ($vouchers->except(array_filter(array_column($rows, 'voucher_id')))->filter(fn (Voucher $v) => $loans || ! in_array($v->voucher_type, self::LOAN_TYPES, true)) as $v) {
            $rows['v-'.$v->getKey()] = ['day' => $v->voucher_date->toDateString(), 'at' => (string) $v->created_at, 'voucher_id' => $v->getKey(), 'goods' => 0, 'dadon' => 0, 'owes_us' => 0];
        }

        usort($rows, fn (array $x, array $y) => [$x['day'], $x['at']] <=> [$y['day'], $y['at']]);
        $said = self::said($vouchers);
        $flocks = self::flocks($b, $vouchers->keys()->all());
        $left = 0;
        $out = [];

        foreach ($rows as $row) {
            $v = $vouchers->get($row['voucher_id']);
            $left += $row['goods'] + $row['dadon'] - $row['owes_us'];
            $out[] = [
                'day' => $row['day'], 'type' => (string) $v?->voucher_type, 'what' => $v === null ? (string) __('feed_dealers.other_entry') : Vouchers::label($v->voucher_type), 'said' => $said[$row['voucher_id']] ?? '', 'flocks' => $flocks[$row['voucher_id']] ?? [],
                'voucher_id' => $row['voucher_id'], 'number' => $v?->number, 'link' => $v !== null && VoucherAccess::canView($v->voucher_type), 'sum' => (int) $v?->total_paisa,
                'goods' => $row['goods'], 'dadon' => $row['dadon'], 'owes_us' => $row['owes_us'], 'left' => $left,
            ];
        }

        return $out;
    }

    /** Dealers with whom something stands open, the most owed first; for the reminder when a flock is over. @return list<array{dealer: FeedDealer, sums: array<string, ?int>}> */
    public static function standing(Business $b): array
    {
        $dealers = self::all($b);
        $sums = self::accounts($b, $dealers->pluck('party_id')->all());

        return $dealers->map(fn (FeedDealer $d) => ['dealer' => $d, 'sums' => self::shown($sums[(string) $d->party_id])])->filter(fn (array $r) => array_filter([$r['sums']['goods'], $r['sums']['dadon'], $r['sums']['owes_us']]) !== [])->sortByDesc(fn (array $r) => $r['sums']['left'])->values()->all();
    }

    // ------------------------------------------------------------------ steps

    /** What was bought or sold, in words. @param Collection<string, Voucher> $vouchers @return array<string, string> */
    private static function said(Collection $vouchers): array
    {
        $en = app()->getLocale() === 'en';
        $items = VoucherLine::withoutGlobalScope('business')->whereIn('voucher_id', $vouchers->keys())->where('line_kind', VoucherLine::ITEM)->leftJoin('units as u', 'u.id', '=', 'voucher_lines.unit_id')->orderBy('line_no')
            ->get(['voucher_lines.voucher_id', 'voucher_lines.description', 'voucher_lines.qty', 'u.name_bn', 'u.name_en'])->groupBy('voucher_id');

        return $vouchers->map(fn (Voucher $v) => isset($items[$v->getKey()]) ? $items[$v->getKey()]->map(fn ($l) => trim($l->description.' '.Display::quantity($l->qty).' '.($en ? $l->name_en : $l->name_bn)))->implode(', ') : (string) $v->notes)->all();
    }

    /** Flocks on the books of each voucher. @param list<string> $ids @return array<string, array<string, string>> voucher id => [batch id => name] */
    private static function flocks(Business $b, array $ids): array
    {
        $out = [];
        $rows = $ids === [] ? [] : DB::table('ledger_entries as e')->join('ledger_lines as l', 'l.entry_id', '=', 'e.id')->join('livestock_batches as b', 'b.operation_id', '=', 'l.operation_id')->join('operations as o', 'o.id', '=', 'b.operation_id')
            ->where('l.business_id', $b->getKey())->whereIn('e.voucher_id', $ids)->distinct()->get(['e.voucher_id', 'b.id', 'o.title']);

        foreach ($rows as $row) {
            $out[(string) $row->voucher_id][(string) $row->id] = (string) $row->title;
        }

        return $out;
    }

    /** @param array<string, mixed> $data @throws DealerException party */
    private static function party(Business $b, array $data): Party
    {
        $mine = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);

        if (filled($data['party_id'] ?? null)) {
            return $mine->find($data['party_id']) ?? throw new DealerException('party', [], 'party_id');
        }

        $name = trim((string) ($data['party_name'] ?? ''));
        $name === '' && throw new DealerException('party', [], 'party_id');

        return $mine->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first() ?? Suppliers::quickAdd($b, $name);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function words(array $data): array
    {
        return ['terms' => ($data['terms'] ?? null) ?: null, 'takes_birds' => (bool) ($data['takes_birds'] ?? false), 'credit_limit_paisa' => ((int) ($data['credit_limit_paisa'] ?? 0)) ?: null, 'note' => ($data['note'] ?? null) ?: null];
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
