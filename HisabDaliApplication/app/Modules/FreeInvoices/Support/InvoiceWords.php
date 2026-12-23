<?php

namespace App\Modules\FreeInvoices\Support;

use App\Models\Business;
use App\Modules\FreeInvoices\Models\FreeInvoice;
use App\Modules\FreeProjects\Support\FreeSettings;
use App\Modules\FreeProjects\Support\Fx;
use App\Support\Display;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Collection;

/** M47.02 Texts for a client in the language of the invoice, to copy into a mail. The software sends nothing. Added by hand (batch 29). */
final class InvoiceWords
{
    /** @param array{due_minor: int} $stand */
    public static function invoice(Business $business, FreeInvoice $invoice, array $stand): string
    {
        $l = $invoice->language;

        return self::in($l, fn () => (string) __('free_invoices.mail.invoice', ['client' => $invoice->party->name, 'number' => (string) $invoice->number(), 'amount' => Fx::showFull($stand['due_minor'] > 0 ? $stand['due_minor'] : $invoice->total_minor, $invoice->currency),
            'due' => self::date($invoice->due_on, $l), 'pay' => self::pay($business, $l), 'business' => $business->name]));
    }

    /** What is open of one client, those that are late first or alone. @param Collection<int, FreeInvoice> $invoices of Invoices::open() */
    public static function remind(Business $business, Collection $invoices): string
    {
        $late = $invoices->filter(fn (FreeInvoice $i) => $i->due_on->toDateString() < FreeSettings::today());
        $rows = ($late->isEmpty() ? $invoices : $late)->values();
        $l = $rows->last()->language;

        return self::in($l, fn () => (string) __('free_invoices.mail.late', ['client' => $rows->first()->party->name, 'pay' => self::pay($business, $l), 'business' => $business->name,
            'list' => $rows->map(fn (FreeInvoice $i) => '- '.__('free_invoices.mail.late_line', ['number' => (string) $i->number(), 'amount' => Fx::showFull($i->due_minor, $i->currency), 'due' => self::date($i->due_on, $l)]))->implode("\n")]));
    }

    /** How to pay, in the business's own words, or empty. */
    public static function payText(Business $business, string $language): string
    {
        return trim((string) (FreeSettings::of($business)['invoice_pay_'.($language === 'bn' ? 'bn' : 'en')] ?? ''));
    }

    /** For a paper or a mail. In English with the name of the month, since not every country puts the day first. */
    public static function date(?DateTimeInterface $day, string $language): string
    {
        return match (true) {
            $day === null => '',
            $language === 'en' => $day->format('j M Y'),
            default => self::in($language, fn () => Display::date($day)),
        };
    }

    private static function pay(Business $business, string $language): string
    {
        $text = self::payText($business, $language);

        return $text === '' ? '' : "\n\n".__('free_invoices.paper.pay').":\n".$text;
    }

    /** @template T @param Closure(): T $do @return T */
    public static function in(string $language, Closure $do): mixed
    {
        $was = app()->getLocale();
        app()->setLocale($language);

        try {
            return $do();
        } finally {
            app()->setLocale($was);
        }
    }
}
