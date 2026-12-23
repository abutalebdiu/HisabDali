<?php

namespace App\Modules\Commission\Support;

use App\Models\Business;
use App\Modules\Billing\Support\FeeSettings;
use App\Modules\Commission\Models\CommissionInvoice;
use App\Modules\Commission\Models\SellerAccount;
use App\Modules\Commission\Models\SellerLedgerEntry as Entry;
use App\Modules\Listings\Support\PublicListings;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\Vat\Support\VatSettings;
use App\Support\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * M18.12 One invoice per seller and month with everything of their ledger
 * that is not a payment: commission, VAT on it, tax at source, what came back,
 * the fees of services (M81, batch 23) and the admin's adjustments. Made on the 1st for the month before (the
 * daily job catches up after a stop) or by hand; an entry is in one invoice
 * only. Payments are not tied to an invoice: they pay the oldest first.
 * The figures are HisabDali's own bill; the form of the VAT paper (মূসক ৬.৩)
 * and the certificate of tax at source wait for the tax adviser. Added by
 * hand (batch 14).
 */
final class CommissionInvoices
{
    /** Every day: last month's invoices that are missing, a reminder before the last day, and who is over it. @return array{made: int, stopped: int} */
    public static function run(): array
    {
        $made = self::make();
        $today = self::today();
        $soon = CommissionInvoice::query()->where('unpaid_paisa', '>', 0)->whereNull('reminded_at')
            ->where('due_on', '>=', $today->toDateString())->where('due_on', '<=', $today->addDays((int) CommissionSettings::get('remind_days'))->toDateString())->with('business')->get();

        foreach ($soon as $invoice) {
            $invoice->forceFill(['reminded_at' => now()])->save();
            self::tell($invoice, 'invoice_soon');
        }

        return ['made' => $made, 'stopped' => SellerStanding::run()];
    }

    /** The invoices of the month before this one, for one seller or all. Returns how many were made. */
    public static function make(?Business $only = null, ?string $adminId = null): int
    {
        $period = self::today()->startOfMonth()->subMonth();
        $made = 0;
        $ids = Entry::query()->whereNotIn('kind', Entry::PAYMENTS)->where('entry_on', '<=', $period->endOfMonth()->toDateString())
            ->whereNotExists(fn ($q) => $q->from('commission_invoice_lines as l')->whereColumn('l.seller_ledger_entry_id', 'seller_ledger_entries.id'))
            ->when($only, fn ($q) => $q->where('business_id', $only->getKey()))->distinct()->pluck('business_id');

        foreach ($ids as $id) {
            try {
                $made += self::one((string) $id, $period, $adminId) === null ? 0 : 1;
            } catch (Throwable $e) {
                Log::error('commission.invoice failed', ['business_id' => (string) $id, 'error' => $e->getMessage()]);
            }
        }

        return $made;
    }

    /**
     * What is still unpaid of each invoice, by the balance: the newest ones
     * are unpaid first, because payments go to the oldest. What is not on an
     * invoice yet is no part of it. The account's row is locked by the caller.
     */
    public static function settle(SellerAccount $account): void
    {
        $invoices = CommissionInvoice::query()->where('business_id', $account->business_id)->orderByDesc('period')->get();

        if ($invoices->isEmpty()) {
            return;
        }

        $open = (int) Entry::query()->where('business_id', $account->business_id)->whereNotIn('kind', Entry::PAYMENTS)
            ->whereNotExists(fn ($q) => $q->from('commission_invoice_lines as l')->whereColumn('l.seller_ledger_entry_id', 'seller_ledger_entries.id'))->sum('amount_paisa');
        $left = max(0, min((int) $account->balance_paisa, (int) $account->balance_paisa - $open));

        foreach ($invoices as $invoice) {
            $unpaid = min(max(0, $invoice->total_paisa), $left);
            $left -= $unpaid;

            if ($invoice->unpaid_paisa !== $unpaid || ($unpaid === 0) !== ($invoice->paid_at !== null)) {
                $invoice->forceFill(['unpaid_paisa' => $unpaid, 'paid_at' => $unpaid === 0 ? ($invoice->paid_at ?? now()) : null])->save();
            }
        }
    }

    private static function one(string $businessId, CarbonImmutable $period, ?string $adminId): ?CommissionInvoice
    {
        return DB::transaction(function () use ($businessId, $period, $adminId) {
            $account = SellerLedger::locked($businessId);
            $entries = Entry::query()->where('business_id', $businessId)->whereNotIn('kind', Entry::PAYMENTS)->where('entry_on', '<=', $period->endOfMonth()->toDateString())
                ->whereNotExists(fn ($q) => $q->from('commission_invoice_lines as l')->whereColumn('l.seller_ledger_entry_id', 'seller_ledger_entries.id'))->orderBy('entry_no')->get();
            $business = Business::query()->find($businessId);

            // Made a moment ago by another run.
            if ($entries->isEmpty() || $business === null || CommissionInvoice::query()->where('business_id', $businessId)->where('period', $period->toDateString())->exists()) {
                return null;
            }

            $sum = fn (string ...$kinds) => (int) $entries->whereIn('kind', $kinds)->sum('amount_paisa');
            $figures = [
                'commission_paisa' => $sum(Entry::COMMISSION, Entry::COMMISSION_BACK),
                'vat_paisa' => $sum(Entry::VAT, Entry::VAT_BACK),
                'tax_paisa' => $sum(Entry::TAX, Entry::TAX_BACK),
                'other_paisa' => $sum(Entry::ADJUSTMENT),
                'fees_paisa' => $sum(...Entry::FEES),
            ];
            // An order with a tax entry and no commission counts too; its goods are the same in both.
            $sold = $entries->whereIn('kind', [Entry::COMMISSION, Entry::TAX])->whereNotNull('seller_order_id')->unique('seller_order_id');
            // M81.09 (batch 23): jobs of a provider of services are counted by their bills.
            $jobs = $entries->whereIn('kind', [Entry::COMMISSION, Entry::SERVICE_FEE, Entry::JOB_FEE])->whereNotNull('service_bill_id')->pluck('service_bill_id')->unique();
            $back = $entries->whereIn('kind', [Entry::COMMISSION_BACK, Entry::TAX_BACK])->unique(fn (Entry $e) => $e->order_return_id ?? $e->dispute_id);
            $public = PublicListings::seller($business);

            $invoice = new CommissionInvoice;
            $invoice->forceFill($figures + [
                'business_id' => $businessId, 'number' => self::nextNumber(), 'period' => $period->toDateString(),
                'issued_on' => self::today()->toDateString(), 'due_on' => self::today()->addDays((int) CommissionSettings::get('pay_days'))->toDateString(),
                'orders' => $sold->count(), 'sales_paisa' => (int) $sold->sum('base_paisa') - (int) $back->sum('base_paisa'),
                'jobs' => $jobs->count(), 'jobs_paisa' => $jobs->isEmpty() ? 0 : (int) ServiceBill::query()->whereIn('id', $jobs)->sum(DB::raw('total_paisa - service_fee_paisa')),
                'total_paisa' => array_sum($figures), 'unpaid_paisa' => 0,
                'issuer' => ['name' => FeeSettings::get('issuer_name'), 'address' => FeeSettings::get('issuer_address'), 'bin' => FeeSettings::get('issuer_bin')],
                'seller' => ['name' => $business->name, 'shop' => $public['name'], 'address' => (string) $business->address, 'bin' => (string) VatSettings::bin($business)],
                'created_by' => $adminId,
            ])->save();

            DB::table('commission_invoice_lines')->insert($entries->map(fn (Entry $e) => [
                'id' => (string) Str::uuid7(), 'commission_invoice_id' => $invoice->getKey(), 'seller_ledger_entry_id' => $e->getKey(),
            ])->all());
            self::settle($account);
            SellerStanding::look($account);
            Audit::record('platform.commission.invoice.issued', $invoice,
                summary: __('seller_dues.audit.invoice', ['number' => $invoice->number, 'seller' => $business->name], 'bn'), meta: ['total_paisa' => $invoice->total_paisa], business: $business);
            self::tell($invoice->refresh(), $invoice->unpaid_paisa > 0 ? 'invoice' : 'invoice_nothing');

            return $invoice;
        });
    }

    private static function tell(CommissionInvoice $invoice, string $key): void
    {
        if ($invoice->business !== null) {
            CommissionNotices::tell($invoice->business, $key, (string) $invoice->number, [
                'number' => $invoice->number, 'total' => (int) $invoice->unpaid_paisa, 'date' => $invoice->due_on->format('d-m-Y'),
            ]);
        }
    }

    /** CI-26-000001, one series for all sellers. */
    private static function nextNumber(): string
    {
        $stem = CommissionSettings::get('number_prefix').'-'.self::today()->format('y').'-';

        if (DB::getDriverName() === 'pgsql') {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('commission_invoices.number'))");
        }

        $last = DB::table('commission_invoices')->where('number', 'like', $stem.'%')->orderByRaw('length(number) DESC, number DESC')->value('number');

        return $stem.str_pad((string) ((int) mb_substr((string) $last, mb_strlen($stem)) + 1), (int) CommissionSettings::get('number_pad'), '0', STR_PAD_LEFT);
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Dhaka')->startOfDay();
    }
}
