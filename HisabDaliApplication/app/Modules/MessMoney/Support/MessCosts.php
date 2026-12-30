<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Home\Support\HomeWords;
use App\Modules\HomeMoney\Support\Receipts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\IncomeExpense\Support\IncomeExpenseSettings;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\MessMoney\Models\MessCost;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * M54.03 The bazar and the other costs of a mess. Paid from the money of the
 * mess = an expense like any other (M13.03); paid by a member from his own
 * pocket = mess_own_cost, which stands to his credit. Who did the shopping is
 * kept in mess_costs, of which this class is the only writer. A cost written
 * on another page (a regular bill) is read from the ledger like the rest.
 *
 * Added by hand (batch 33).
 */
final class MessCosts
{
    public const TYPES = ['expense', 'mess_own_cost'];

    public const POCKET = 'pocket';

    /** Headings with a button of their own on the form of other costs: rent, electricity gas and water, cook and cleaner, internet, repairs, other. */
    public const USUAL = ['5100', '5110', '5140', '5150', '5160', '5290'];

    /**
     * One cost. $data: head (account), paisa, day, words, key (uuid of the form), who (member: did the shopping, or whose
     * pocket; null = nobody named), from (POCKET or an account).
     *
     * @param  array<string, mixed>  $data
     */
    public static function write(Business $business, array $data, string $userId, ?UploadedFile $photo = null): Voucher
    {
        SystemAccounts::ensure($business, Mess::ACCOUNT);

        return self::withPhoto($business, $photo, function (?string $path) use ($business, $data, $userId) {
            Mess::lock($business);
            $had = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('client_uuid', strtolower((string) $data['key']))->first();

            if ($had !== null) {
                Receipts::drop($path);

                return $had;
            }

            [$type, $header, $lines, $who] = self::parts($business, $data);
            $voucher = Vouchers::create($business, $type, $header + ['client_uuid' => $data['key']], $lines, $userId);
            self::mark($voucher, $who, $userId);
            Receipts::attach($voucher, $path, $userId);

            return $voucher;
        });
    }

    /** @param array<string, mixed> $data as for write() */
    public static function correct(Business $business, Voucher $old, array $data, string $userId, ?UploadedFile $photo = null): Voucher
    {
        return self::withPhoto($business, $photo, function (?string $path) use ($business, $old, $data, $userId) {
            Mess::lock($business);
            $old = self::locked($business, $old, $userId);
            [$type, $header, $lines, $who] = self::parts($business, $data);
            $why = (string) __('mess_money.reasons.corrected', [], 'bn');

            if ($type === $old->voucher_type) {
                $new = Vouchers::correct($old, $why, $header, $lines, $userId);
            } else {
                // From the money of the mess to somebody's pocket, or back: another kind of entry.
                Vouchers::reverse($old, $why, $userId);
                $new = Vouchers::create($business, $type, ['ref_voucher_id' => $old->getKey()] + $header, $lines, $userId);
            }

            self::mark($new, $who, $userId);
            Receipts::move($old, $new);
            Receipts::attach($new, $path, $userId);

            return $new;
        });
    }

    public static function undo(Business $business, Voucher $voucher, string $why, string $userId): void
    {
        DB::transaction(function () use ($business, $voucher, $why, $userId) {
            Mess::lock($business);
            Vouchers::reverse(self::locked($business, $voucher, $userId), (string) __('mess_money.reasons.'.$why, [], 'bn'), $userId);
        });
    }

    /** Who did the shopping goes along when another page corrects the entry (Vouchers::correct). */
    public static function follow(Voucher $old, Voucher $new): void
    {
        $mark = MessCost::query()->withoutGlobalScope('business')->find($old->getKey());
        $mark === null || self::mark($new, $mark->member_id, $mark->created_by);
    }

    /** Written with one heading and paid at once from one place, as the form here writes it. */
    public static function isPlain(Voucher $voucher): bool
    {
        $kinds = $voucher->lines->countBy('line_kind')->all();

        return $voucher->voucher_type === 'mess_own_cost' ? $kinds == [VoucherLine::ACCOUNT => 1]
            : $voucher->voucher_type === 'expense' && $kinds == [VoucherLine::ACCOUNT => 1, VoucherLine::PAYMENT => 1] && (int) $voucher->paid_paisa === (int) $voucher->total_paisa && $voucher->party_id === null && $voucher->operation_id === null && $voucher->asset_id === null
                && ! DB::table('recurring_bill_runs')->where('paid_voucher_id', $voucher->getKey())->exists();
    }

    /** Headings of costs by id, those of a mess first. @return array<string, array{code: string, name: string}> */
    public static function headings(Business $business): array
    {
        $order = array_flip([Ways::BAZAR, ...self::USUAL]);

        return Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()->headings('expense')->whereNotIn('code', IncomeExpenseSettings::codes('not_offered.expense'))->orderBy('code')->get()
            ->sortBy(fn (Account $a) => [$order[$a->code] ?? 99, $a->code])->mapWithKeys(fn (Account $a) => [(string) $a->getKey() => ['code' => (string) $a->code, 'name' => MonthBook::headName((string) $a->code, (string) $a->name_bn, (string) $a->name_en)]])->all();
    }

    /** Whose turn the bazar is on a day (M54.03, MessMeals), or null. */
    public static function shopperOn(Business $business, string $day): ?MessMember
    {
        return class_exists(\App\Modules\MessMeals\Support\Turns::class) ? \App\Modules\MessMeals\Support\Turns::shopperOn($business, $day) : null;
    }

    /**
     * Costs of a time from the ledger, newest first; what was undone within it is left out.
     *
     * @return list<array{id: ?string, type: ?string, number: ?string, day: string, code: string, heads: string, words: ?string, paisa: int, who: ?string, who_id: ?string, member_id: ?string, pocket: bool, created_by: ?string, created_at: ?string, posted: bool, photo: bool}>
     */
    public static function rows(Business $business, string $from, string $until): array
    {
        $names = [];
        $out = [];
        $rows = DB::table('ledger_lines as l')->join('ledger_entries as e', 'e.id', '=', 'l.entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->leftJoin('vouchers as v', 'v.id', '=', 'e.voucher_id')
            ->leftJoin('mess_costs as c', 'c.voucher_id', '=', 'v.id')->leftJoin('mess_members as m', 'm.id', '=', 'c.member_id')->leftJoin('parties as p', 'p.id', '=', DB::raw('COALESCE(m.party_id, CASE WHEN v.voucher_type = \'mess_own_cost\' THEN v.party_id END)'))
            ->leftJoin('home_receipts as r', 'r.voucher_id', '=', 'v.id')
            ->where('l.business_id', $business->getKey())->where('a.account_type', 'expense')->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until])
            ->groupBy('v.id', 'v.number', 'v.voucher_type', 'v.notes', 'v.created_by', 'v.created_at', 'v.status', 'c.member_id', 'p.id', 'p.name', 'r.id')->groupByRaw('CASE WHEN v.id IS NULL THEN e.id END')
            ->selectRaw("v.id, v.number, v.voucher_type, v.notes, v.created_by, v.created_at, v.status, c.member_id, p.id as who_id, p.name as who, r.id as photo, min(l.entry_date) as day, max(e.posted_at) as at, sum(l.debit - l.credit) as paisa, min(a.code) as code, string_agg(distinct a.id::text, ',') as heads")
            ->orderByDesc('day')->orderByDesc('at')->get();

        foreach (Account::query()->withoutGlobalScope('business')->whereIn('id', $rows->pluck('heads')->flatMap(fn ($h) => explode(',', (string) $h))->unique()->all())->get() as $a) {
            $names[(string) $a->getKey()] = MonthBook::headName((string) $a->code, (string) $a->name_bn, (string) $a->name_en);
        }

        foreach ($rows as $r) {
            if ((int) $r->paisa === 0) {
                continue;
            }

            $out[] = ['id' => $r->id, 'type' => $r->voucher_type, 'number' => $r->number, 'day' => substr((string) $r->day, 0, 10), 'code' => (string) $r->code, 'heads' => implode(', ', array_map(fn ($h) => $names[$h] ?? '', explode(',', (string) $r->heads))),
                'words' => HomeWords::show($r->notes), 'paisa' => (int) $r->paisa, 'who' => $r->who, 'who_id' => $r->who_id, 'member_id' => $r->member_id, 'pocket' => $r->voucher_type === 'mess_own_cost', 'created_by' => $r->created_by, 'created_at' => $r->created_at,
                'posted' => $r->status === 'posted', 'photo' => $r->photo !== null];
        }

        return $out;
    }

    /** Day and sum of the bazar of a time, without any name, so that a member can check the rate. @return list<array{day: string, paisa: int}> */
    public static function bazarDays(Business $business, string $from, string $until): array
    {
        return DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $business->getKey())->where('a.code', Ways::BAZAR)->where('l.is_closing', false)->whereBetween('l.entry_date', [$from, $until])
            ->groupBy('l.entry_date')->havingRaw('SUM(l.debit) <> SUM(l.credit)')->orderBy('l.entry_date')->selectRaw('l.entry_date as day, SUM(l.debit) - SUM(l.credit) as paisa')->get()->map(fn ($r) => ['day' => substr((string) $r->day, 0, 10), 'paisa' => (int) $r->paisa])->all();
    }

    // ------------------------------------------------------------- inside

    /** @return array{0: string, 1: array<string, mixed>, 2: list<array<string, mixed>>, 3: ?string} type, header, lines, member */
    private static function parts(Business $business, array $data): array
    {
        Months::needOpen($business, $data['day']);
        isset(self::headings($business)[$data['head']]) || throw new MessException('mess_money.errors.head', 'head');
        $who = null;

        if (($data['who'] ?? null) !== null) {
            $who = Mess::member($business, $data['who']) ?? throw new MessException('unknown_member', 'who');
            $who->isHere($data['day']) || throw new MessException('not_here', 'who', ['name' => $who->name()]);
        }

        $line = ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $data['head'], 'amount_paisa' => (int) $data['paisa'], 'side' => 'debit'];
        $header = ['voucher_date' => $data['day'], 'notes' => ($data['words'] ?? '') !== '' ? $data['words'] : null];

        if ($data['from'] === self::POCKET) {
            $who === null && throw new MessException('mess_money.errors.whose_pocket', 'who');

            return ['mess_own_cost', $header + ['party_id' => $who->party_id], [$line], (string) $who->getKey()];
        }

        isset(MessCash::places($business)[$data['from']]) || throw new MessException('mess_money.errors.place', 'from');
        [$header, $lines] = CategoryVouchers::build('expense', ['voucher_date' => $data['day'], 'notes' => $data['words'] ?? null, 'lines' => [['account_id' => $data['head'], 'amount_paisa' => (int) $data['paisa']]], 'payments' => [['account_id' => $data['from'], 'amount_paisa' => (int) $data['paisa']]]]);

        return ['expense', array_diff_key($header, ['client_uuid' => 1]), $lines, $who === null ? null : (string) $who->getKey()];
    }

    private static function mark(Voucher $voucher, ?string $memberId, ?string $userId): void
    {
        $row = MessCost::query()->withoutGlobalScope('business')->find($voucher->getKey());

        if ($memberId === null) {
            $row?->delete();

            return;
        }

        ($row ?? new MessCost)->forceFill(['voucher_id' => $voucher->getKey(), 'business_id' => $voucher->business_id, 'member_id' => $memberId, 'created_by' => $row?->created_by ?? $userId])->save();
    }

    private static function locked(Business $business, Voucher $voucher, string $userId): Voucher
    {
        $voucher = Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('voucher_type', self::TYPES)->whereKey($voucher->getKey())->lockForUpdate()->with('lines')->firstOrFail();
        self::isPlain($voucher) && MessCash::mayChange($voucher, $userId) || throw new MessException('mess_money.errors.not_yours');
        // The month it counts in: what a phone wrote into a closed month stands in the next one (MonthGate, batch 51).
        $day = $voucher->journal_entry_id === null ? null : DB::table('ledger_entries')->where('id', $voucher->journal_entry_id)->value('entry_date');
        Months::needOpen($business, substr((string) ($day ?? $voucher->getRawOriginal('voucher_date')), 0, 10), 'form');

        return $voucher;
    }

    /** @param callable(?string): Voucher $do */
    private static function withPhoto(Business $business, ?UploadedFile $photo, callable $do): Voucher
    {
        $path = Receipts::keep($photo, (string) $business->getKey());

        try {
            return DB::transaction(fn () => $do($path));
        } catch (Throwable $e) {
            Receipts::drop($path);

            throw $e;
        }
    }
}
