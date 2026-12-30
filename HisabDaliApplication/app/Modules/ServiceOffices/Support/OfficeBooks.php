<?php

namespace App\Modules\ServiceOffices\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\BuyerEntries\Models\BuyerEntry;
use App\Modules\BuyerEntries\Support\BuyerBooks;
use App\Modules\BuyerEntries\Support\BuyerEntryException;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceOffices\Models\OfficeEntry;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M81.16 A bill of the office that is paid, written as an expense in the
 * books of the business it is tied to: only by somebody's press, once, and
 * only by who may write an expense there (BuyerBooks, as an online order,
 * M17.06). Out of the main cash box; the business changes it there like any
 * other expense. Taken back there, it can be written again. When the
 * provider undoes a payment or takes more later, the expense keeps its sum:
 * the office is told (told, off) and puts it right by one more press (right),
 * never by itself (batch 51). Added by hand (batch 48).
 */
final class OfficeBooks
{
    /** @throws OfficeException|BuyerEntryException */
    public static function write(User $user, ServiceOffice $office, string $billId): OfficeEntry
    {
        OfficeRules::must($user, (string) $office->getKey(), 'pay,manage');
        $office->business_id !== null || throw new OfficeException('no_business');

        return DB::transaction(function () use ($user, $office, $billId) {
            $bill = ServiceBill::query()->whereKey($billId)->whereHas('booking', fn ($q) => $q->where('service_office_id', $office->getKey()))->with('booking.officePlace')->lockForUpdate()->firstOrFail();
            $entry = OfficeEntry::query()->with('voucher')->where('service_bill_id', $bill->getKey())->first();

            if ($entry?->stands()) {
                return $entry;
            }

            ! $bill->isOpen() && $bill->paid_paisa > 0 || throw new OfficeException('not_paid');
            $voucher = BuyerBooks::run((string) $office->business_id, (string) $user->getKey(), function (Business $business) use ($bill, $user) {
                BuyerBooks::mustAllow($business, BuyerEntry::EXPENSE);

                return CategoryVouchers::record($business, 'expense', [
                    'voucher_date' => self::day($business, $bill->paid_at->copy()->timezone('Asia/Dhaka')->toDateString()),
                    'receipt_no' => (string) $bill->number,
                    'notes' => __('service_offices.books.note', ['service' => $bill->booking->words(), 'provider' => $bill->provider_name, 'place' => (string) $bill->booking->officePlace?->label]),
                    'lines' => [['account_id' => self::heading($business)->getKey(), 'amount_paisa' => $bill->paid_paisa]],
                    'payments' => [['account_id' => BuyerBooks::cash($business)->getKey(), 'amount_paisa' => $bill->paid_paisa]],
                ], (string) $user->getKey());
            });
            $entry ??= (new OfficeEntry)->forceFill(['service_bill_id' => $bill->getKey(), 'service_office_id' => $office->getKey()]);
            $entry->forceFill(['business_id' => $office->business_id, 'voucher_id' => $voucher->getKey(), 'amount_paisa' => $bill->paid_paisa, 'written_by' => $user->getKey(), 'written_at' => now()])->save();
            Audit::record('commerce.service_office.written', $office, summary: __('service_offices.audit.written', ['office' => $office->name, 'number' => $bill->number], 'bn'), meta: ['voucher' => (string) $voucher->number], business: (string) $office->business_id);

            return $entry->setRelation('voucher', $voucher);
        });
    }

    /**
     * Expenses in the own books that are not the sum the bill was paid with, the newest bill first. @return Collection<int, OfficeEntry> with bill and voucher
     */
    public static function off(ServiceOffice $office): Collection
    {
        return OfficeEntry::query()->where('service_office_id', $office->getKey())->with(['voucher', 'bill.booking'])->whereHas('voucher', fn ($q) => $q->where('status', Voucher::POSTED))
            ->whereHas('bill', fn ($q) => $q->whereColumn('service_bills.paid_paisa', '!=', 'service_office_entries.amount_paisa'))->orderByDesc('written_at')->orderBy('id')->limit(50)->get();
    }

    /** A payment of this bill was undone: whoever pays or manages hears that the own books say another sum. Called by Bills::undo; never stops it. */
    public static function told(ServiceBill $bill, string $once): void
    {
        $entry = OfficeEntry::query()->with('voucher')->where('service_bill_id', $bill->getKey())->first();
        $office = $entry?->stands() && $entry->amount_paisa !== $bill->paid_paisa ? ServiceOffice::query()->find($entry->service_office_id) : null;

        if ($office !== null) {
            [$book, $paid] = [$entry->amount_paisa, $bill->paid_paisa];
            $who = array_values(array_unique([...OfficeRules::who((string) $office->getKey(), 'pay'), ...OfficeRules::who((string) $office->getKey(), 'manage')]));
            OfficeNotices::users($who, $office, 'books_off', $once, fn () => ['number' => Display::digits((string) $bill->number), 'book' => Money::show($book), 'paid' => Money::show($paid)], route('account.service_offices.bills', $office, absolute: false));
        }
    }

    /**
     * The expense as the bill was really paid: taken back and written anew with that sum, in the same heading and account; nothing paid any more = only taken back.
     *
     * @param  int  $seen  what the page said is paid now: a bill that moved meanwhile is looked at again
     *
     * @throws OfficeException|BuyerEntryException
     */
    public static function right(User $user, ServiceOffice $office, string $billId, int $seen): OfficeEntry
    {
        OfficeRules::must($user, (string) $office->getKey(), 'pay,manage');

        return DB::transaction(function () use ($user, $office, $billId, $seen) {
            $bill = ServiceBill::query()->whereKey($billId)->lockForUpdate()->firstOrFail();
            $entry = OfficeEntry::query()->with('voucher')->where('service_office_id', $office->getKey())->where('service_bill_id', $bill->getKey())->firstOrFail();

            if (! $entry->stands() || $entry->amount_paisa === $bill->paid_paisa) {
                // Pressed twice, or taken back there meanwhile.
                return $entry;
            }

            $seen === $bill->paid_paisa || throw new OfficeException('books_moved');
            $new = BuyerBooks::run((string) $entry->business_id, (string) $user->getKey(), function (Business $business) use ($bill, $entry, $user) {
                BuyerBooks::mustAllow($business, BuyerEntry::EXPENSE);
                Access::allows('core.ledger.expense.reverse') || throw new BuyerEntryException('no_right', ['business' => $business->name]);
                $old = $entry->voucher;
                $why = (string) __('service_offices.books.why', ['number' => $bill->number]);

                if ($bill->paid_paisa === 0) {
                    Vouchers::reverse($old, $why, (string) $user->getKey());

                    return $old;
                }

                $lines = $old->lines()->withoutGlobalScope('business')->get();
                [$header, $lines] = CategoryVouchers::build('expense', [
                    'voucher_date' => self::day($business, $old->voucher_date->toDateString()), 'receipt_no' => (string) $bill->number, 'notes' => $old->notes,
                    'lines' => [['account_id' => $lines->firstWhere('line_kind', 'account')->account_id, 'amount_paisa' => $bill->paid_paisa]],
                    // Corrected there by hand it may have no money in it any more.
                    'payments' => [['account_id' => $lines->firstWhere('line_kind', 'payment')?->account_id ?? BuyerBooks::cash($business)->getKey(), 'amount_paisa' => $bill->paid_paisa]],
                ]);

                return Vouchers::correct($old, $why, $header, $lines, (string) $user->getKey());
            });
            $from = $entry->amount_paisa;
            $entry->forceFill(['voucher_id' => $new->getKey(), 'amount_paisa' => $bill->paid_paisa, 'written_by' => $user->getKey(), 'written_at' => now()])->save();
            Audit::record('commerce.service_office.righted', $office, summary: __('service_offices.audit.righted', ['office' => $office->name, 'number' => $bill->number], 'bn'), meta: ['voucher' => (string) $new->number, 'from_paisa' => $from, 'to_paisa' => $bill->paid_paisa], business: (string) $entry->business_id);

            return $entry->setRelation('voucher', $new->refresh());
        });
    }

    /** The expense was put right on a page of the own books (Vouchers::correct): it stays the expense of this bill, or the bill could be written a second time. */
    public static function follow(Voucher $old, Voucher $new): void
    {
        $old->voucher_type !== 'expense' || OfficeEntry::query()->where('voucher_id', $old->getKey())->update(['voucher_id' => $new->getKey()]);
    }

    /** The day it was paid, or today when that day is closed in the own books. */
    private static function day(Business $business, string $day): string
    {
        $closed = $business->getAttribute('lock_date');

        return $closed !== null && $day <= Carbon::parse($closed)->toDateString() ? Carbon::now('Asia/Dhaka')->toDateString() : $day;
    }

    private static function heading(Business $business): Account
    {
        $codes = array_map(strval(...), (array) OfficeRules::get('expense_accounts'));
        $have = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()->headings('expense')->whereIn('code', $codes)->get()->keyBy('code');

        foreach ($codes as $code) {
            if ($have->has($code)) {
                return $have->get($code);
            }
        }

        return BuyerBooks::heading($business, 'expense', 'expense_accounts');
    }
}
