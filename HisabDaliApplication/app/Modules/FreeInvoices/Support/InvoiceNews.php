<?php

namespace App\Modules\FreeInvoices\Support;

use App\Models\Business;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use App\Support\Fields\CustomFields;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * M47.02 In the app only, once for each invoice: the day after it was due,
 * when something is still to come. It names the number and the day, never the
 * client or the sum. A day the job missed is told later. Added by hand (batch 29).
 */
final class InvoiceNews
{
    /** @return int notices written */
    public static function run(): int
    {
        $today = CarbonImmutable::parse(FreeSettings::today());
        $rows = FreeInvoice::query()->withoutGlobalScope('business')->where('state', FreeInvoice::ISSUED)->whereBetween('due_on', [$today->subDays((int) config('hisabdali.freelance.late_back_days', 7))->toDateString(), $today->subDay()->toDateString()])
            ->whereRaw('total_minor > '.Invoices::PAID)->with('voucher')->orderBy('due_on')->orderBy('id')->get()->groupBy('business_id');
        $told = 0;

        foreach (Business::query()->where('status', 'active')->whereIn('id', $rows->keys()->all())->orderBy('id')->get() as $business) {
            // One business that fails does not hold up the others.
            try {
                if (! FreeSettings::of($business)['invoice_late_notice'] || ! in_array('M47', CustomFields::modulesOn($business), true)) {
                    continue;
                }

                foreach ($rows[(string) $business->getKey()] as $invoice) {
                    $say = fn (string $key) => collect(['bn', 'en'])->mapWithKeys(fn (string $l) => [$l => InvoiceWords::in($l, fn () => (string) __('free_invoices.news.'.$key, ['number' => Display::digits((string) $invoice->number()), 'day' => Display::date($invoice->due_on)]))])->all();
                    $told += Notify::send($business, null, 'freelance.invoice_late', ['title' => $say('late_title'), 'body' => $say('late'), '_dedupe' => (string) $invoice->getKey(), '_subject_type' => 'free_invoice', '_subject_id' => (string) $invoice->getKey()], route('panel.free_invoices.show', $invoice, false)) > 0 ? 1 : 0;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $told;
    }
}
