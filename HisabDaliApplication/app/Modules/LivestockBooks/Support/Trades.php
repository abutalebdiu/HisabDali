<?php

namespace App\Modules\LivestockBooks\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BuyerAdvances\Support\Advances;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Models\LivestockTradeLine;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M30.02 The only writer of livestock_trades and livestock_trade_lines:
 * buying, selling, eating at home and giving away.
 *
 *  - The money is one voucher (livestock_purchase, livestock_sale or
 *    livestock_home_use), with the animal or batch on it; giving away, and
 *    eating without a price, have none.
 *  - Heads go in and out through Heads; its row ids are kept on the lines.
 *  - The voucher first: an animal that is gone takes no voucher any more.
 *  - undo() takes money and heads back together, and so does reversing the
 *    voucher from its own page (TradeKeeper).
 *  - Selling the milk of all while one waits after a medicine: her milk was
 *    kept apart (kept, batch 36), or it was mixed and needs a tick and a reason.
 *  - Lock order: the business, the unit when there is one, then the rest.
 *
 * Added by hand (batch 25).
 */
final class Trades
{
    /** Voucher type of a kind of trade. */
    public const VOUCHERS = [LivestockTrade::BUY => 'livestock_purchase', LivestockTrade::SALE => 'livestock_sale', LivestockTrade::HOME => 'livestock_home_use'];

    /** Why heads go, as Heads::take() says it. */
    private const WHY = [LivestockTrade::SALE => 'sold', LivestockTrade::HOME => 'home', LivestockTrade::GIVE => 'given'];

    /**
     * $data: form_key, kind, done_on, what (heads or a kind of produce),
     * counted (buying: they are in the number already), lines (list of
     * kind_id, kind_name, heads, qty, unit, name, amount_paisa), party_id or
     * party_name, pay (now|part|due), paid_paisa, payment_account_id,
     * commission_paisa, transport_paisa, toll_paisa and broker_paisa (batch 36:
     * toll of the haat and broker, paid by oneself like the carriage, buying or
     * selling), wait_ok, wait_reason, note; pay may be "before" when buying: an
     * animal that was paid for before the books began (batch 36),
     * shared_from (batch 35: eggs or milk of several days sold at once are
     * shared by what was written from this day to done_on), kept (batch 36:
     * milk of all, without that of the animals that wait after a medicine),
     * booked_ok (batch 36, M59.04: only from FatSales, which asked).
     * wait_asked (batch 36: the milk was given out day by day and those days
     * were asked then, MilkRounds; the bill of a month does not ask again).
     * gone (batch 47, M85.04: these fish left the pond before, when they were
     * sent to the arot; whoever took them out gives them back, FishSales),
     * kept_paisa (batch 47: what the arotdar took off beside his commission,
     * as [word of livestock_books.kept => paisa]).
     *
     * @param  LivestockUnit|LivestockBatch|null  $of  null: milk or eggs of several together
     * @param  array<string, mixed>  $data
     *
     * @throws LivestockBooksException and those of Livestock and Vouchers
     */
    public static function write(Business $business, LivestockUnit|LivestockBatch|null $of, array $data, ?string $userId): LivestockTrade
    {
        return DB::transaction(function () use ($business, $of, $data, $userId) {
            $batch = $of instanceof LivestockBatch ? $of : null;
            $unit = self::lock($business, $batch?->unit ?? $of);
            $again = LivestockTrade::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            $kind = (string) $data['kind'];
            $heads = $data['what'] === LivestockTradeLine::HEADS;
            self::fits($unit, $batch, $kind, $heads);
            $lines = self::lines($unit, $kind, $data);
            $total = array_sum(array_column($lines, 'amount_paisa'));

            if ($unit !== null && empty($data['gone'])) {
                Heads::checkDay($unit, $batch, (string) $data['done_on']);
            }
            // Batch 36 (M59.04): an animal a buyer booked is sold on the page of its sales, where the advance is used or somebody else is ticked.
            if ($kind === LivestockTrade::SALE && $heads && empty($data['booked_ok']) && ($booked = Advances::standing($business, (string) $unit->getKey())) !== null) {
                throw new LivestockBooksException('booked', ['name' => $unit->label(), 'who' => $booked->party->name]);
            }
            if ($kind === LivestockTrade::BUY) {
                self::notTwice($unit, $batch, $lines, (bool) ($data['counted'] ?? false));
            }

            $apart = $kind !== LivestockTrade::BUY && $unit === null && $data['what'] === 'milk' && ! empty($data['kept']) ? array_map('strval', array_keys(Waiting::milk($business, (string) $data['done_on']))) : [];
            $wait = $kind === LivestockTrade::BUY || ! empty($data['wait_asked']) ? [] : Waiting::on($business, $unit, $batch, (string) $data['what'], (string) $data['done_on'], $apart);

            if ($wait !== []) {
                self::waited($wait, $data);
            }

            $party = self::party($business, $kind, $data);
            $voucher = $total > 0 && isset(self::VOUCHERS[$kind]) ? self::voucher($business, $unit, $batch, $party, $lines, $total, $data, $userId, $apart) : null;

            $trade = new LivestockTrade;
            $trade->forceFill([
                'business_id' => $business->getKey(), 'form_key' => $data['form_key'], 'kind' => $kind, 'done_on' => $data['done_on'], 'livestock_unit_id' => $unit?->getKey(), 'livestock_batch_id' => $batch?->getKey(), 'party_id' => $party,
                'voucher_id' => $voucher?->getKey(), 'total_paisa' => $total, 'commission_paisa' => (int) ($data['commission_paisa'] ?? 0), 'transport_paisa' => (int) ($data['transport_paisa'] ?? 0),
                'toll_paisa' => (int) ($data['toll_paisa'] ?? 0), 'broker_paisa' => (int) ($data['broker_paisa'] ?? 0), 'kept_paisa' => $kind === LivestockTrade::SALE ? array_sum(self::keptParts($data)) : 0,
                'wait_until' => $wait === [] ? null : max(array_column($wait, 'until')), 'wait_reason' => $wait === [] ? null : $data['wait_reason'], 'note' => $data['note'] ?? null, 'created_by' => $userId,
            ])->save();

            foreach ($lines as $i => $line) {
                (new LivestockTradeLine)->forceFill(array_diff_key($line, ['kind_name' => 1]) + [
                    'business_id' => $business->getKey(), 'livestock_trade_id' => $trade->getKey(), 'line_no' => $i + 1,
                    'livestock_record_id' => $heads && empty($data['gone']) ? self::move($batch ?? $unit, $kind, $line, $data, $userId) : null,
                ])->save();
            }

            KeptMilk::mark($business, $apart, (string) $data['done_on'], ['morning', 'evening'], $userId, $trade);
            Audit::record('agri.livestock.trade.created', $trade, summary: self::said('created', $trade, $batch ?? $unit),
                meta: array_filter(['kind' => $kind, 'what' => $data['what'], 'total_paisa' => $total, 'voucher' => $voucher?->number, 'wait_until' => $trade->wait_until?->toDateString(), 'wait_reason' => $trade->wait_reason, 'milk_kept_apart' => count($apart)]), business: $business);

            return $trade;
        });
    }

    /**
     * It was written wrongly: the money and the heads go back together.
     *
     * @throws LivestockBooksException undone, and those of Livestock and Vouchers
     */
    public static function undo(LivestockTrade $trade, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($trade, $reason, $userId) {
            self::hold($trade);
            $row = LivestockTrade::query()->withoutGlobalScope('business')->whereKey($trade->getKey())->lockForUpdate()->firstOrFail();

            if ($row->isUndone()) {
                throw new LivestockBooksException('undone', [], 'reason');
            }

            if ($row->voucher?->status === Voucher::POSTED) {
                // TradeKeeper gives the heads back.
                Vouchers::reverse($row->voucher, $reason, $userId);
            } else {
                self::release($row, $reason, $userId);
            }

            $trade->refresh();
        });
    }

    /** Mark the trade undone and give its heads back. For undo() and TradeKeeper, inside their transaction. */
    public static function release(LivestockTrade $trade, string $reason, ?string $userId): void
    {
        if ($trade->isUndone()) {
            return;
        }

        $trade->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 300)])->save();

        foreach ($trade->lines->whereNotNull('livestock_record_id')->reverse() as $line) {
            Heads::giveBack((string) $line->livestock_record_id, $reason, $userId);
        }

        KeptMilk::release($trade);

        // What hangs on a sale goes free with it, such as the milk on a bill (batch 36).
        foreach ((array) LivestockBooksSettings::get('followers') as $follower) {
            $follower::released($trade, $reason, $userId);
        }

        Audit::record('agri.livestock.trade.undone', $trade, summary: self::said('undone', $trade, $trade->batch ?? $trade->unitRow), meta: ['kind' => $trade->kind, 'total_paisa' => $trade->total_paisa, 'reason' => $reason], business: (string) $trade->business_id);
    }

    /** Hold the unit of a trade, as write() does. */
    public static function hold(LivestockTrade $trade): void
    {
        self::lock(Business::query()->findOrFail($trade->business_id), $trade->unitRow);
    }

    // ------------------------------------------------------------------ steps

    private static function lock(Business $business, ?LivestockUnit $unit): ?LivestockUnit
    {
        if ($unit === null) {
            Business::query()->whereKey($business->getKey())->lockForUpdate()->first();

            return null;
        }

        $row = Heads::lock($unit);

        if ((string) $row->business_id !== (string) $business->getKey()) {
            throw new LivestockBooksException('unit');
        }

        return $row->load('asset');
    }

    /** @throws LivestockBooksException unit, batch, buy_heads */
    private static function fits(?LivestockUnit $unit, ?LivestockBatch $batch, string $kind, bool $heads): void
    {
        if ($unit === null && ($heads || $kind === LivestockTrade::BUY)) {
            throw new LivestockBooksException('unit');
        }
        if ($kind === LivestockTrade::BUY && ! $heads) {
            throw new LivestockBooksException('buy_heads', [], 'what');
        }
        if ($unit !== null && $unit->isAnimal() === ($batch !== null)) {
            throw new LivestockBooksException('batch');
        }
        if ($heads && $unit->isAnimal() && $kind !== LivestockTrade::BUY && Heads::of($unit)->alive < 1) {
            throw new LivestockBooksException('gone', ['name' => $unit->label()]);
        }
    }

    /**
     * The lines, checked: at least one, each with a number, a weight or an amount that says something.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     *
     * @throws LivestockBooksException lines, heads, amount
     */
    private static function lines(?LivestockUnit $unit, string $kind, array $data): array
    {
        $what = (string) $data['what'];
        $heads = $what === LivestockTradeLine::HEADS;
        $out = [];

        foreach (array_values($data['lines'] ?? []) as $i => $line) {
            $n = $heads && $unit->isAnimal() ? 1 : (int) ($line['heads'] ?? 0);
            $qty = filled($line['qty'] ?? null) && (float) $line['qty'] > 0 ? (string) $line['qty'] : null;
            $amount = $kind === LivestockTrade::GIVE ? 0 : (int) ($line['amount_paisa'] ?? 0);

            // Fish are told by weight; nobody counts them in the water.
            if ($heads && $n < 1 && ! ($unit->isPond() && $qty !== null)) {
                throw new LivestockBooksException($unit->isPond() ? 'fish' : 'heads', [], 'lines.'.$i.'.heads');
            }
            if (! $heads && $qty === null) {
                throw new LivestockBooksException('qty', [], 'lines.'.$i.'.qty');
            }
            if ($amount <= 0 && in_array($kind, [LivestockTrade::BUY, LivestockTrade::SALE], true)) {
                throw new LivestockBooksException('amount', [], 'lines.'.$i.'.amount');
            }

            $out[] = [
                'what' => $what, 'name' => ($line['name'] ?? '') ?: (($line['kind_name'] ?? '') ?: null), 'livestock_batch_kind_id' => ($line['kind_id'] ?? '') ?: null, 'kind_name' => ($line['kind_name'] ?? '') ?: null,
                'heads' => $heads && $n > 0 ? $n : null, 'qty' => $qty, 'unit' => $qty === null ? null : ($heads ? 'kg' : self::unitOf($what, ($line['unit'] ?? '') ?: null)), 'amount_paisa' => $amount,
            ];
        }

        return $out === [] ? throw new LivestockBooksException('lines', [], 'lines') : $out;
    }

    /** Milk and eggs are told in one unit; dung goes by the bag or the trip too (batch 35), and the rest in the unit of its line. */
    private static function unitOf(string $what, ?string $said): string
    {
        $usual = LivestockBooksSettings::get('produce')[$what] ?? null;

        return $usual === null || ($what === 'dung' && in_array($said, (array) LivestockBooksSettings::get('units'), true)) ? ($said ?? $usual ?? 'kg') : $usual;
    }

    /**
     * An animal is bought once; heads that are in the number of a batch already are paid for once.
     *
     * @param  list<array<string, mixed>>  $lines
     *
     * @throws LivestockBooksException bought_already, counted_more, not_there
     */
    private static function notTwice(LivestockUnit $unit, ?LivestockBatch $batch, array $lines, bool $counted): void
    {
        $before = LivestockTrade::query()->withoutGlobalScope('business')->standing()->where('kind', LivestockTrade::BUY);

        if ($batch === null) {
            if ((clone $before)->where('livestock_unit_id', $unit->getKey())->exists()) {
                throw new LivestockBooksException('bought_already', ['name' => $unit->label()]);
            }

            return;
        }

        if (! $counted) {
            return;
        }

        $paid = (int) LivestockTradeLine::query()->withoutGlobalScope('business')->whereIn('livestock_trade_id', $before->where('livestock_batch_id', $batch->getKey())->select('id'))->sum('heads');
        $there = Heads::of($batch)->in;

        if ($paid + array_sum(array_column($lines, 'heads')) > $there) {
            throw new LivestockBooksException('counted_more', ['n' => Display::number(max(0, $there - $paid))], 'counted');
        }
    }

    /** Selling before the days after a medicine are over needs a tick and a reason. @param list<array{name: string, until: string}> $wait @param array<string, mixed> $data @throws LivestockBooksException wait, wait_reason */
    private static function waited(array $wait, array $data): void
    {
        if (empty($data['wait_ok'])) {
            throw new LivestockBooksException('wait', ['who' => Waiting::text($wait)], 'wait_ok');
        }
        if (mb_strlen(trim((string) ($data['wait_reason'] ?? ''))) < (int) LivestockBooksSettings::get('reason_min')) {
            throw new LivestockBooksException('wait_reason', [], 'wait_reason');
        }
    }

    /** Buyer or seller: chosen, or a new name. One who has exactly this name already is not made twice. Open since batch 47: a hatchery sells to the same people (M85.05). @param array<string, mixed> $data */
    public static function party(Business $business, string $kind, array $data): ?string
    {
        if (filled($data['party_id'] ?? null)) {
            return (string) $data['party_id'];
        }

        $name = trim((string) ($data['party_name'] ?? ''));

        if ($name === '') {
            return null;
        }

        $same = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if ($same !== null) {
            return (string) $same->getKey();
        }
        if ($kind === LivestockTrade::BUY) {
            return (string) Suppliers::quickAdd($business, $name)->getKey();
        }

        $party = new Party(['name' => $name]);
        $party->forceFill(['business_id' => $business->getKey()])->save();
        $party->roles()->create(['role_key' => 'customer']);
        Audit::record('core.party.party.created', $party, summary: __('livestock_books.audit.party', ['name' => $party->name], 'bn'), meta: ['source' => 'livestock_form'], business: $business);

        return (string) $party->getKey();
    }

    /** @param list<array<string, mixed>> $lines @param array<string, mixed> $data @throws LivestockBooksException paid, account, party */
    private static function voucher(Business $business, ?LivestockUnit $unit, ?LivestockBatch $batch, ?string $party, array $lines, int $total, array $data, ?string $userId, array $apart = []): Voucher
    {
        $kind = (string) $data['kind'];
        $what = (string) $data['what'];
        $id = fn (string $code) => (string) SystemAccounts::ensure($business, $code)->getKey();
        $income = $what === LivestockTradeLine::HEADS ? LivestockBooksSettings::SOLD : LivestockBooksSettings::PRODUCE;
        $account = $id($kind === LivestockTrade::BUY ? LivestockBooksSettings::BOUGHT : $income);
        $rows = [];

        // Milk or eggs of several together: shared by what was written down for each that day.
        $shares = $unit === null ? Shares::of($business, $what, (string) $data['done_on'], $total, ($data['shared_from'] ?? null) ?: null, $apart) : [];

        foreach ($shares as $share) {
            $rows[] = ['line_kind' => 'account', 'account_id' => $account, 'amount_paisa' => $share['paisa'], 'asset_id' => $share['asset_id'], 'operation_id' => $share['operation_id'], 'description' => $share['name']];
        }

        foreach ($shares === [] ? $lines : [] as $line) {
            $rows[] = ['line_kind' => 'account', 'account_id' => $account, 'amount_paisa' => $line['amount_paisa'], 'description' => self::words($line)];
        }

        $rows = [...$rows, ...($kind === LivestockTrade::HOME ? [['line_kind' => 'payment', 'account_id' => $id(LivestockBooksSettings::DRAWINGS), 'amount_paisa' => $total]] : self::payment($business, $kind, $total, $data))];

        $voucher = Vouchers::create($business, self::VOUCHERS[$kind], [
            'voucher_date' => $data['done_on'], 'party_id' => $kind === LivestockTrade::HOME ? null : $party, 'asset_id' => $unit?->asset_id, 'operation_id' => $batch?->operation_id,
            'notes' => mb_substr(implode(', ', array_filter([$batch?->label() ?? $unit?->label(), implode(', ', array_map(self::words(...), $lines)), $data['note'] ?? null])), 0, 300),
        ], $rows, $userId);

        if ($party !== null && $kind !== LivestockTrade::HOME && (int) $voucher->total_paisa > (int) $voucher->paid_paisa) {
            CategoryVouchers::giveRole($party, $kind === LivestockTrade::BUY ? Suppliers::ROLE : 'customer');
        }

        return $voucher;
    }

    /** What was paid at once, what the arat kept, and carriage, toll and broker. @param array<string, mixed> $data @return list<array<string, mixed>> @throws LivestockBooksException */
    private static function payment(Business $business, string $kind, int $total, array $data): array
    {
        $commission = $kind === LivestockTrade::SALE ? (int) ($data['commission_paisa'] ?? 0) : 0;
        $parts = $kind === LivestockTrade::SALE ? self::keptParts($data) : [];
        $kept = $commission + array_sum($parts);
        // Toll of the haat stands on the heading of carriage, the broker on that of commission (batch 36; to confirm with the accountant).
        $charges = array_filter(['transport' => (int) ($data['transport_paisa'] ?? 0), 'toll' => (int) ($data['toll_paisa'] ?? 0), 'broker' => (int) ($data['broker_paisa'] ?? 0)], fn (int $p) => $p > 0);
        $before = $kind === LivestockTrade::BUY && ($data['pay'] ?? null) === 'before';

        if ($before && $charges !== []) {
            throw new LivestockBooksException('before_charges', [], 'transport');
        }
        $paid = match ($data['pay'] ?? 'now') {
            'due' => 0,
            'part' => (int) ($data['paid_paisa'] ?? 0),
            default => $total - $kept,
        };

        if ($kept > $total) {
            throw new LivestockBooksException('commission', ['total' => Money::show($total)], 'commission');
        }
        if ($paid + $kept > $total) {
            throw new LivestockBooksException('paid', ['total' => Money::show($total - $kept)], 'paid');
        }
        if ($paid + $kept < $total && blank($data['party_id'] ?? null) && blank($data['party_name'] ?? null)) {
            throw new LivestockBooksException('party', [], 'party_id');
        }
        if (! $before && ($paid > 0 || $charges !== []) && blank($data['payment_account_id'] ?? null)) {
            throw new LivestockBooksException('account', [], 'payment_account_id');
        }

        $code = fn (string $what) => (string) Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', LivestockBooksSettings::account($business, $what))->value('id');
        $rows = [];

        if ($before) {
            return [['line_kind' => 'payment', 'account_id' => (string) SystemAccounts::ensure($business, LivestockBooksSettings::OPENING)->getKey(), 'amount_paisa' => $total, 'description' => __('livestock_books.fields.before', [], 'bn'), 'meta' => ['before' => true]]];
        }
        if ($paid > 0) {
            $rows[] = ['line_kind' => 'payment', 'account_id' => $data['payment_account_id'], 'amount_paisa' => $paid];
        }
        if ($commission > 0) {
            $rows[] = ['line_kind' => 'payment', 'account_id' => $code('commission'), 'amount_paisa' => $commission, 'description' => __('livestock_books.fields.commission', [], 'bn'), 'meta' => ['kept' => true]];
        }
        // Batch 47 (M85.04): ice, labour, toll and carriage the arotdar took off stand on the heading of carriage, as the toll of a haat does (to confirm with the accountant).
        foreach ($parts as $part => $paisa) {
            $rows[] = ['line_kind' => 'payment', 'account_id' => $code('transport'), 'amount_paisa' => $paisa, 'description' => __('livestock_books.kept.'.$part, [], 'bn'), 'meta' => ['kept' => true]];
        }
        foreach ($charges as $charge => $paisa) {
            $rows[] = ['line_kind' => 'charge', 'account_id' => $code($charge === 'broker' ? 'commission' : 'transport'), 'amount_paisa' => $paisa, 'paid_from_account_id' => $data['payment_account_id'], 'description' => __('livestock_books.fields.'.$charge, [], 'bn')];
        }

        return $rows;
    }

    /** What was taken off beside the commission. @param array<string, mixed> $data @return array<string, int> */
    private static function keptParts(array $data): array
    {
        return array_filter(array_map('intval', array_intersect_key((array) ($data['kept_paisa'] ?? []), array_flip(LivestockTrade::KEPT))), fn (int $p) => $p > 0);
    }

    /** Heads out or in for one line; null when they are in the number already. @param array<string, mixed> $line @param array<string, mixed> $data */
    private static function move(LivestockUnit|LivestockBatch $of, string $kind, array $line, array $data, ?string $userId): ?string
    {
        $more = ['kind_id' => $line['livestock_batch_kind_id'], 'kind_name' => $line['kind_name'], 'kg' => $line['qty'], 'owner' => 'livestock_books'];

        if ($kind !== LivestockTrade::BUY) {
            return Heads::take($of, (int) $line['heads'], self::WHY[$kind], (string) $data['done_on'], $userId, $more);
        }

        // An animal is on the list from the day it was added; a batch may get more later.
        return $of instanceof LivestockUnit || ! empty($data['counted']) ? null : Heads::put($of, (int) $line['heads'], 'bought', (string) $data['done_on'], $userId, $more);
    }

    /** "রুই ২০ কেজি", "১২টি, ২৪ কেজি", "দুধ ১০ লিটার": for the voucher, in Bangla. @param array<string, mixed> $line */
    private static function words(array $line): string
    {
        return TradeWords::line($line, 'bn');
    }

    private static function said(string $what, LivestockTrade $trade, LivestockUnit|LivestockBatch|null $of): string
    {
        return (string) __('livestock_books.audit.'.$what, ['kind' => __('livestock_books.trades.'.$trade->kind, [], 'bn'), 'who' => $of?->label() ?? __('livestock_books.together', [], 'bn'), 'total' => Money::show($trade->total_paisa)], 'bn');
    }
}
