<?php

namespace App\Modules\ServiceOffices\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\User;
use App\Modules\BuyerEntries\Models\BuyerEntry;
use App\Modules\BuyerEntries\Support\BuyerBooks;
use App\Modules\BuyerEntries\Support\BuyerEntryException;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceOffices\Models\OfficeEntry;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M81.16 A bill of the office that is paid, written as an expense in the
 * books of the business it is tied to: only by somebody's press, once, and
 * only by who may write an expense there (BuyerBooks, as an online order,
 * M17.06). Out of the main cash box; the business changes it there like any
 * other expense. Taken back there, it can be written again. Added by hand
 * (batch 48).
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
