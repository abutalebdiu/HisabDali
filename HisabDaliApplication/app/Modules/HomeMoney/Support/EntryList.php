<?php

namespace App\Modules\HomeMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M52.01 The entries of a home for its pages: the newest of every kind the
 * reader may see, and the month of expenses or income with its sums by
 * heading. Names and money of a page of entries are looked up at once, never
 * one by one. Reads only. Added by hand (batch 32).
 */
final class EntryList
{
    /** The newest entries. @return list<array{voucher: Voucher, title: string, words: ?string, place: string, paisa: int, side: string, url: ?string}> */
    public static function recent(Business $business): array
    {
        $types = array_values(array_unique([...Entries::TYPES, ...VoucherAccess::visibleTypes()]));
        $vouchers = Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())->posted()->whereIn('voucher_type', $types)
            ->orderByDesc('voucher_date')->orderByDesc('created_at')->limit((int) HomeMoneySettings::get('recent'))->get();

        return self::rows($vouchers);
    }

    /** One month of a kind, narrowed by the filters of the page. @param array{account_id?: ?string, payment_account_id?: ?string, q?: ?string} $filters @return Builder<Voucher> */
    public static function month(string $kind, string $month, array $filters): Builder
    {
        $first = CarbonImmutable::parse($month.'-01');

        return CategoryVouchers::query($kind, $filters + ['from' => $first->toDateString(), 'to' => $first->endOfMonth()->toDateString(), 'status' => 'posted']);
    }

    /**
     * @param  iterable<Voucher>  $vouchers
     * @return list<array{voucher: Voucher, title: string, words: ?string, place: string, paisa: int, side: string, url: ?string}> side: in, out or moved
     */
    public static function rows(iterable $vouchers): array
    {
        $vouchers = collect($vouchers)->values();
        $ids = $vouchers->map(fn (Voucher $v) => (string) $v->getKey())->all();

        if ($ids === []) {
            return [];
        }

        $lines = VoucherLine::withoutGlobalScope('business')->whereIn('voucher_id', $ids)->whereIn('line_kind', [VoucherLine::ACCOUNT, VoucherLine::PAYMENT])->orderBy('line_no')
            ->get(['voucher_id', 'line_kind', 'account_id'])->groupBy(fn ($l) => (string) $l->voucher_id);
        // What each did to the money there is.
        $money = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('e.voucher_id', $ids)->where('e.entry_kind', '<>', 'reversal')->where('a.is_payment_account', true)
            ->groupBy('e.voucher_id')->selectRaw('e.voucher_id, SUM(l.debit) - SUM(l.credit) AS net')->pluck('net', 'voucher_id');
        $names = self::names($lines->flatten(1)->pluck('account_id'));

        return $vouchers->map(function (Voucher $v) use ($lines, $money, $names) {
            $id = (string) $v->getKey();
            $of = fn (string $kind) => ($lines[$id] ?? collect())->where('line_kind', $kind)->map(fn ($l) => $names[(string) $l->account_id] ?? null)->filter()->unique()->values();
            $net = (int) ($money[$id] ?? 0);
            $entry = in_array($v->voucher_type, Entries::KINDS, true);
            $move = $v->voucher_type === 'account_transfer';

            return [
                'voucher' => $v,
                'title' => $entry ? $of(VoucherLine::ACCOUNT)->implode(', ') : self::label((string) $v->voucher_type),
                'words' => $v->notes,
                'place' => $move ? __('home_money.from_to', ['from' => (string) $of(VoucherLine::PAYMENT)->first(), 'to' => (string) $of(VoucherLine::ACCOUNT)->first()]) : $of(VoucherLine::PAYMENT)->implode(', '),
                'paisa' => $entry || $move ? (int) $v->total_paisa : ($net !== 0 ? abs($net) : (int) $v->total_paisa),
                'side' => match (true) {
                    $move => 'moved',
                    $v->voucher_type === Entries::EXPENSE => 'out',
                    $v->voucher_type === Entries::INCOME => 'in',
                    default => $net > 0 ? 'in' : ($net < 0 ? 'out' : 'moved'),
                },
                'url' => in_array($v->voucher_type, Entries::TYPES, true) ? route('panel.home_money.show', $v) : (VoucherAccess::canSee($v) ? route('panel.vouchers.show', $v) : null),
            ];
        })->all();
    }

    /** Rows by day: "2026-12-24" => rows. @return array<string, list<array<string, mixed>>> */
    public static function byDay(array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            $out[$row['voucher']->voucher_date->format('Y-m-d')][] = $row;
        }

        return $out;
    }

    /** "আজ", "গতকাল" or the date. */
    public static function dayLabel(string $day): string
    {
        $today = CarbonImmutable::now('Asia/Dhaka');

        return match ($day) {
            $today->toDateString() => __('home_money.today'),
            $today->subDay()->toDateString() => __('home_money.yesterday'),
            default => Display::date(CarbonImmutable::parse($day)),
        };
    }

    /** For the paper and the file. @return array{columns: list<array<string, mixed>>, rows: list<array<string, string>>} */
    public static function table(Collection $vouchers): array
    {
        $c = fn (string $key, bool $money = false) => ['key' => $key, 'label' => (string) __('home_money.cols.'.$key), 'money' => $money, 'align' => $money ? 'right' : 'left'];

        return [
            'columns' => [$c('day'), $c('heading'), $c('words'), $c('account'), $c('amount', true)],
            'rows' => array_map(fn (array $r) => ['day' => Display::date($r['voucher']->voucher_date), 'heading' => $r['title'], 'words' => (string) $r['words'], 'account' => $r['place'], 'amount' => Money::show($r['paisa'])], self::rows($vouchers)),
        ];
    }

    /** The kind of a voucher in the words of a home, where its own name sounds like bookkeeping. */
    private static function label(string $type): string
    {
        return trans()->has('home_money.types.'.$type) ? __('home_money.types.'.$type) : Vouchers::label($type);
    }

    /** @return array<string, string> */
    private static function names(Collection $ids): array
    {
        return Account::withoutGlobalScope('business')->whereIn('id', $ids->filter()->unique()->values()->all())->get()->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => $a->label()])->all();
    }
}
