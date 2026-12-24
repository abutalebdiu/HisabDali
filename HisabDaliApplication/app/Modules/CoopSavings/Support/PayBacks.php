<?php

namespace App\Modules\CoopSavings\Support;

use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\CoopLoans\Support\MemberLoans;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopSavings\Models\CoopSavingBack;
use App\Modules\CoopSavings\Models\CoopSavingRow;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M49.02 Savings paid back to a member, or to somebody who was one: never
 * more than there is, and with a yes when a loan is open or nothing would be
 * left. When the society set a sum for it (off at the start), more than that
 * waits until another login says yes; the money is written on that day.
 *
 *     coop_saving_back: Dr 2200 the member / Cr money
 *
 * The only writer of coop_saving_backs. Added by hand (batch 30).
 */
final class PayBacks
{
    /**
     * @param  array{series: string, sum: int, day: string, account_id: string, note?: ?string, yes?: bool, key: string}  $form
     *
     * @throws CoopException more_than_there, loan_open, empties, waiting_there
     */
    public static function ask(Business $business, Party $party, array $form, string $userId): CoopSavingBack
    {
        return DB::transaction(function () use ($business, $party, $form, $userId) {
            Members::lock($business);
            $before = self::query($business)->where('form_key', $form['key'])->first();

            if ($before !== null) {
                return $before;
            }

            $back = new CoopSavingBack;
            $back->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'series' => $form['series'], 'state' => CoopSavingBack::WAITING, 'day' => $form['day'], 'amount_paisa' => $form['sum'], 'account_id' => $form['account_id'],
                'note' => blank($form['note'] ?? null) ? null : $form['note'], 'yes' => (bool) ($form['yes'] ?? false), 'form_key' => $form['key'], 'asked_by' => $userId]);
            self::check($back, $party);

            if (self::needsSecond($business, $form['sum'])) {
                self::query($business)->where('party_id', $party->getKey())->where('state', CoopSavingBack::WAITING)->exists() && throw Savings::no('waiting_there', ['name' => (string) $party->name], 'sum');
                $back->save();
                self::log('asked', $back, $party);

                return $back;
            }

            self::pay($business, $back, $party, $userId);

            return $back;
        });
    }

    /** The second person says yes: the money is given today. @throws CoopException not_waiting, same_person, more_than_there */
    public static function approve(CoopSavingBack $back, string $userId): CoopSavingBack
    {
        return self::answer($back, function (CoopSavingBack $back, Party $party) use ($userId) {
            (string) $back->asked_by === $userId && throw Savings::no('same_person');
            $back->day = CoopSettings::today();
            self::check($back, $party);
            self::pay($back->business, $back->forceFill(['answered_by' => $userId, 'answered_at' => now()]), $party, $userId);
        });
    }

    /** No, by the second person (refused), or not wanted any more, by who asked (dropped). @throws CoopException not_waiting */
    public static function refuse(CoopSavingBack $back, ?string $words, string $userId): CoopSavingBack
    {
        return self::answer($back, function (CoopSavingBack $back, Party $party) use ($words, $userId) {
            $state = (string) $back->asked_by === $userId ? CoopSavingBack::DROPPED : CoopSavingBack::REFUSED;
            $back->forceFill(['state' => $state, 'answered_by' => $userId, 'answered_at' => now(), 'answer_words' => blank($words) ? null : mb_substr((string) $words, 0, 200)])->save();
            self::log($state, $back, $party);
        });
    }

    /** Must another login say yes to a sum? */
    public static function needsSecond(Business $business, int $sum): bool
    {
        $above = CoopSettings::of($business)['back_approve_paisa'] ?? null;

        return $above !== null && $sum > (int) $above;
    }

    /** What the member still owes on loans of the society (M49.03). */
    public static function loan(Party $party): int
    {
        return class_exists(MemberLoans::class) ? MemberLoans::owed($party) : 0;
    }

    // ------------------------------------------------------------------ steps

    private static function check(CoopSavingBack $back, Party $party): void
    {
        $there = min(Savings::bySeries($party)[$back->series] ?? 0, Savings::balance($party));
        $back->amount_paisa > $there && throw Savings::no('more_than_there', ['sum' => Money::show(max(0, $there))], 'sum');
        // A day before the money came would leave less than nothing in the book of that day.
        $then = Savings::balances((string) $party->business_id, [(string) $party->getKey()], $back->day->toDateString())[(string) $party->getKey()] ?? 0;
        $back->amount_paisa > $then && throw Savings::no('not_yet_there', ['date' => Display::date($back->day), 'sum' => Money::show(max(0, $then))], 'day');

        if ($back->yes) {
            return;
        }

        ($loan = self::loan($party)) > 0 && throw Savings::no('loan_open', ['name' => (string) $party->name, 'sum' => Money::show($loan)], 'yes');
        Members::isActive($party) && $back->amount_paisa === Savings::balance($party) && throw Savings::no('empties', ['name' => (string) $party->name], 'yes');
    }

    private static function pay(Business $business, CoopSavingBack $back, Party $party, string $userId): void
    {
        $words = $back->series === Savings::MAIN ? null : (Savings::states($business, [(string) $party->getKey()], CoopSettings::today())[(string) $party->getKey()][$back->series]['name'] ?? Savings::name($back->series));
        $voucher = Vouchers::create($business, 'coop_saving_back', ['voucher_date' => $back->day->toDateString(), 'party_id' => (string) $party->getKey(), 'notes' => $back->note], [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, Savings::ACCOUNT)->getKey(), 'side' => 'debit', 'amount_paisa' => $back->amount_paisa, 'description' => $words],
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) $back->account_id, 'side' => 'credit', 'amount_paisa' => $back->amount_paisa],
        ], $userId);
        $back->forceFill(['state' => CoopSavingBack::PAID, 'voucher_id' => $voucher->getKey()])->save();
        (new CoopSavingRow)->forceFill(['business_id' => $business->getKey(), 'party_id' => $party->getKey(), 'voucher_id' => $voucher->getKey(), 'series' => $back->series, 'way' => CoopSavingRow::OUT, 'day' => $back->day->toDateString(), 'saving_paisa' => $back->amount_paisa])->save();
        self::log('paid', $back, $party);
    }

    /** @param \Closure(CoopSavingBack, Party): void $do */
    private static function answer(CoopSavingBack $back, \Closure $do): CoopSavingBack
    {
        return DB::transaction(function () use ($back, $do) {
            Members::lock($back->business);
            $back = CoopSavingBack::query()->withoutGlobalScope('business')->with(['party', 'business'])->whereKey($back->getKey())->lockForUpdate()->firstOrFail();
            $back->state === CoopSavingBack::WAITING || throw Savings::no('not_waiting');
            $do($back, $back->party);

            return $back;
        });
    }

    private static function query(Business $business): Builder
    {
        return CoopSavingBack::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    private static function log(string $what, CoopSavingBack $back, Party $party): void
    {
        Audit::record('community.association.saving.back_'.$what, $back, summary: __('coop_savings.audit.back_'.$what, ['name' => $party->name], 'bn'), meta: ['day' => $back->day->toDateString()], business: (string) $back->business_id);
    }
}
