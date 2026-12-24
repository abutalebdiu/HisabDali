<?php

namespace App\Modules\FlatCharges\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\FlatCharges\Models\FlatReceipt;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\FundBook;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuePlans;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M50.02 Money of flats taken: of one, or a sheet of many in one press; all
 * or nobody, once for a form. The only writer of flat_receipts.
 *
 *     flat_charge: Dr money / Cr 4979 charge, 4981 other dues, 4978 fine; the flat as asset, who paid as party
 *     what goes into a fund (reserve fund 4982, a levy for a fund 4981): a voucher of its own on that fund, in the same press
 *
 * What somebody pays goes to the oldest due first, what is more is paid
 * ahead. The fine is what who takes the money writes, and income only now.
 * Added by hand (batch 31).
 */
final class Taking
{
    /**
     * @param  array<string, array{sum?: ?int, fine?: ?int, why?: ?string, party_id?: ?string, only?: ?string}>  $rows  flat id => paisa; nothing written = did not come; party_id: who paid, else who pays the charge
     * @param  array{account_id: string, day: string, key: string, note?: ?string}  $form
     * @return Collection<int, FlatReceipt> one for each flat that paid
     *
     * @throws FlatException|VoucherException|\App\Modules\Ledger\Support\PostingException nobody_came, not_flat, party, sum_max, over, day_later
     */
    public static function take(Business $business, array $rows, array $form, string $userId): Collection
    {
        return DB::transaction(function () use ($business, $rows, $form, $userId) {
            // Everybody who writes for flats waits here; the same form then finds what the first one did.
            Flats::lock($business);
            $before = FlatReceipt::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $form['key'])->orderBy('created_at')->orderBy('id')->get();

            if ($before->isNotEmpty()) {
                return $before;
            }

            $rows = array_filter($rows, fn (array $r) => (int) ($r['sum'] ?? 0) + (int) ($r['fine'] ?? 0) > 0);
            $rows === [] && throw Charges::no('nobody_came', [], 'rows');
            $form['day'] > FlatSettings::today() && throw Charges::no('day_later', [], 'day');
            $flats = Flats::active($business)->filter(fn (Flat $f) => isset($rows[(string) $f->getKey()]))->values();
            $flats->count() === count($rows) || throw Charges::no('not_flat', [], 'rows');
            $ids = $flats->map(fn (Flat $f) => (string) $f->getKey())->all();
            $states = Charges::states($business, $ids, $form['day']);
            $plans = Charges::plans((string) $business->getKey(), $ids);
            $paid = Charges::paid((string) $business->getKey(), $ids);
            $rule = Fines::rule($business);
            $parts = [];

            foreach ($flats as $flat) {
                $id = (string) $flat->getKey();
                $row = $rows[$id];
                Rates::most($flat, (int) ($row['sum'] ?? 0) + (int) ($row['fine'] ?? 0));
                $parts[$id] = Charges::spread($plans[$id] ?? [], $paid[$id] ?? [], (int) ($row['sum'] ?? 0), $form['day'], $row['only'] ?? null);
                $parts[$id]['over'] > 0 && throw Charges::no('over', ['flat' => $flat->label(), 'sum' => Money::show($parts[$id]['over'])], 'rows');
            }

            // Funds first, then the business, as a single payment does.
            Funds::lockAll((string) $business->getKey());
            $reserve = self::reserve($business, $parts, $userId);
            $made = collect();

            foreach ($flats as $flat) {
                $id = (string) $flat->getKey();
                $row = $rows[$id];
                $asked = Fines::ask($rule, $states[$id], $form['day']);
                $fine = (int) ($row['fine'] ?? 0);
                $party = self::party($business, $flat, $row['party_id'] ?? null);
                $receipt = new FlatReceipt;
                $receipt->forceFill(['business_id' => $business->getKey(), 'asset_id' => $id, 'party_id' => $party?->getKey(), 'day' => $form['day'], 'account_id' => $form['account_id'],
                    // Settled now, also when less was taken or it was left out. Money only for a single due settles no month.
                    'fine_asked_paisa' => $asked['paisa'], 'fined_until' => in_array($row['only'] ?? null, [null, Charges::CHARGE], true) || $fine > 0 ? $asked['until'] : null, 'fine_why' => $fine < $asked['paisa'] && filled($row['why'] ?? null) ? mb_substr(trim((string) $row['why']), 0, 200) : null,
                    'note' => blank($form['note'] ?? null) ? null : mb_substr(trim((string) $form['note']), 0, 150), 'form_key' => $form['key'], 'created_by' => $userId])->save();
                self::vouchers($business, $receipt, $flat, $party, $parts[$id]['rows'], $fine, $reserve, $userId);
                $made->push($receipt);
            }

            Audit::record('community.building.charge.taken', $business, summary: __('flat_charges.audit.taken', ['n' => Display::number($made->count()), 'date' => Display::date(CarbonImmutable::parse($form['day']))], 'bn'), meta: ['flats' => $made->count(), 'day' => $form['day']], business: $business);

            return $made;
        });
    }

    /** All of a receipt that still stands was a mistake. @throws FlatException|VoucherException undone, reason, fund_short */
    public static function undo(FlatReceipt $receipt, string $reason, string $userId): void
    {
        DB::transaction(function () use ($receipt, $reason, $userId) {
            Flats::lock(Business::query()->findOrFail($receipt->business_id));
            $left = $receipt->vouchers()->where('vouchers.status', Voucher::POSTED)->orderBy('vouchers.id')->get();
            $left->isEmpty() && throw Charges::no('undone', [], 'reason');
            Funds::lockAll((string) $receipt->business_id);
            $left->each(fn (Voucher $v) => Vouchers::reverse($v, $reason, $userId));
            $receipt->unsetRelation('vouchers');
            Audit::record('community.building.charge.undone', $receipt, summary: __('flat_charges.audit.undone', ['flat' => $receipt->flat->label(), 'date' => Display::date($receipt->day)], 'bn'), meta: ['reason' => $reason], business: (string) $receipt->business_id);
        });
    }

    /** A receipt of this business, or null. */
    public static function find(Business $business, ?string $id): ?FlatReceipt
    {
        return $id !== null && \Illuminate\Support\Str::isUuid($id) ? FlatReceipt::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['flat', 'party', 'account', 'vouchers.lines.account'])->find($id) : null;
    }

    /** The owner's account is deleted and the building closed with it: the words beside the receipts and why something was let off go; the books stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        DB::table('flat_receipts')->whereIn('business_id', clone $closed)->update(['note' => null, 'fine_why' => null, 'party_id' => null]);
        // The days stay, so that the sums stay what they were.
        DB::table('schedules')->whereIn('business_id', clone $closed)->whereIn('schedule_type', DuePlans::BY_ASSET)->whereRaw("attributes->'let_off' is not null")
            ->update(['attributes' => DB::raw("jsonb_set(attributes, '{let_off}', (select jsonb_object_agg(k, '-') from jsonb_object_keys(attributes->'let_off') k))")]);
    }

    // ------------------------------------------------------------------ steps

    /** The reserve fund, made at the first need. @param array<string, array{rows: list<array<string, mixed>>, over: int}> $parts */
    private static function reserve(Business $business, array $parts, string $userId): ?string
    {
        if (! collect($parts)->contains(fn (array $p) => collect($p['rows'])->contains('kind', Charges::RESERVE))) {
            return null;
        }

        $there = Fund::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', Fund::RESERVE)->where('active', true)->orderBy('sort')->orderBy('created_at')->value('id');

        return (string) ($there ?? FundBook::reserve($business, $userId)->getKey());
    }

    /** Who paid: somebody of this business, else who pays the charge; nobody when no owner is written yet. */
    private static function party(Business $business, Flat $flat, ?string $partyId): ?Party
    {
        return blank($partyId) ? Flats::payer($flat) : (Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereKey($partyId)->first() ?? throw Charges::no('party', [], 'party_id'));
    }

    /** One voucher for each fund, the general one first. @param list<array{kind: string, fund_id: ?string, day: ?string, title: ?string, paisa: int}> $rows */
    private static function vouchers(Business $business, FlatReceipt $receipt, Flat $flat, ?Party $party, array $rows, int $fine, ?string $reserve, string $userId): void
    {
        $line = fn (string $account, string $side, int $sum, ?string $words = null) => ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $account, 'side' => $side, 'amount_paisa' => $sum, 'description' => $words];
        $account = fn (string $kind) => (string) SystemAccounts::ensure($business, Charges::ACCOUNTS[$kind])->getKey();
        $byFund = ['' => []];

        foreach (collect($rows)->groupBy(fn (array $r) => implode('|', [$r['kind'] === Charges::RESERVE ? $reserve : $r['fund_id'], $r['kind'], $r['kind'] === Charges::EXTRA ? $r['title'] : ''])) as $key => $same) {
            [$fund, $kind, $title] = explode('|', (string) $key, 3);
            $byFund[$fund][] = $line($account($kind), 'credit', (int) $same->sum('paisa'), $title !== '' ? mb_substr($title, 0, 100) : self::months($same->pluck('day')));
        }

        $fine > 0 && $byFund[''][] = $line($account(Charges::FINE), 'credit', $fine);

        foreach (array_filter($byFund) as $fund => $lines) {
            $voucher = Vouchers::create($business, 'flat_charge', ['voucher_date' => $receipt->day->toDateString(), 'party_id' => $party === null ? null : (string) $party->getKey(), 'asset_id' => (string) $flat->getKey(), 'fund_id' => $fund === '' ? null : $fund, 'notes' => $receipt->note, 'meta' => ['receipt_id' => (string) $receipt->getKey()]],
                [$line((string) $receipt->account_id, 'debit', array_sum(array_column($lines, 'amount_paisa'))), ...$lines], $userId);
            DB::table('flat_receipt_vouchers')->insert(['voucher_id' => $voucher->getKey(), 'receipt_id' => $receipt->getKey(), 'business_id' => $business->getKey()]);
        }
    }

    /** "অক্টোবর ২০২৬" or "অক্টোবর ২০২৬ - ডিসেম্বর ২০২৬" of the days a payment is for; words of a record, so in Bangla. @param Collection<int, ?string> $days */
    private static function months(Collection $days): ?string
    {
        $months = $days->filter()->map(fn (string $d) => substr($d, 0, 7))->unique()->sort()->values();

        return $months->isEmpty() ? null : Rates::month($months->first(), 'bn').($months->count() > 1 ? ' - '.Rates::month($months->last(), 'bn') : '');
    }
}
