<?php

namespace App\Modules\Quotations\Support;

use App\Models\Business;
use Illuminate\Support\Facades\Route;

/**
 * The batch-9 contracts this module (and M12.09 Challans) codes against,
 * in one place: the M12.08 print layout (PrintTemplates, contract 1), the
 * M13.18 VAT book (Vat, contract 3) and the M12.06 price-list lookup
 * (PriceLists, contract 2). Each call goes to the real class when it is
 * there; while that module is missing it falls back to plain values, so a
 * quotation still prints and saves (no VAT, item sale price). Added by hand.
 */
final class Bridges
{
    private const PRINT_LAYOUT = 'App\\Modules\\PrintTemplates\\Support\\PrintLayout';

    private const VAT_BOOK = 'App\\Modules\\Vat\\Support\\VatBook';

    private const PRICE_BOOK = 'App\\Modules\\PriceLists\\Support\\PriceBook';

    /**
     * Contract 1: PrintLayout::for($business, $docType). Fallback: the business
     * profile in the page language, A4, no logo.
     *
     * @return array<string, mixed>
     */
    public static function layout(Business $business, string $docType, ?string $paper = null): array
    {
        if (class_exists(self::PRINT_LAYOUT)) {
            return (self::PRINT_LAYOUT)::for($business, $docType, null, $paper);
        }

        return [
            'template_id' => null,
            'paper' => in_array($paper, ['a4', 'a5', 'thermal80'], true) ? $paper : 'a4',
            'language' => app()->getLocale() === 'en' ? 'en' : 'bn',
            'business_name' => (string) $business->name,
            'address' => (string) ($business->address ?? ''),
            'phone' => (string) (($business->settings ?? [])['memo_phone'] ?? ''),
            'tin' => '',
            'bin' => '',
            'logo_url' => null,
            'show_logo' => false,
            'header_text' => '',
            'footer_text' => '',
            'signatures' => [],
            'show_signature' => false,
        ];
    }

    /** Contract 1: PrintLayout::num — Bangla digits when the layout is in Bangla. */
    public static function num(array $layout, string|int|float $value): string
    {
        if (class_exists(self::PRINT_LAYOUT)) {
            return (self::PRINT_LAYOUT)::num($layout, $value);
        }

        $text = (string) $value;

        return ($layout['language'] ?? 'bn') === 'bn'
            ? strtr($text, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'])
            : $text;
    }

    /** Money for a print page: "৳১,২০০.০০" in a Bangla layout, "৳1,200.00" in an English one. */
    public static function money(array $layout, int $paisa): string
    {
        $fixed = number_format(abs($paisa) / 100, 2, '.', '');
        [$whole, $part] = explode('.', $fixed);
        $last3 = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        $grouped = $rest === '' ? $last3 : preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;

        return '৳'.self::num($layout, $grouped.'.'.$part);
    }

    /** A quantity for a print page, without trailing zeros. */
    public static function qty(array $layout, string|int|float $value): string
    {
        return self::num($layout, rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.'));
    }

    /** Contract 3: VatBook::enabled. False while the Vat module is missing. */
    public static function vatEnabled(Business $business): bool
    {
        return class_exists(self::VAT_BOOK) && (bool) (self::VAT_BOOK)::enabled($business);
    }

    /**
     * Contract 3: VatBook::lineVat on an amount after discount; kind "none"
     * and 0 while VAT is off or the module is missing.
     *
     * @return array{rate_id: ?string, kind: string, percent: string, vat_paisa: int}
     */
    public static function lineVat(Business $business, string $itemId, int $amountPaisa, string $date): array
    {
        if (! self::vatEnabled($business)) {
            return ['rate_id' => null, 'kind' => 'none', 'percent' => '0.00', 'vat_paisa' => 0];
        }

        $vat = (array) (self::VAT_BOOK)::lineVat($business, $itemId, $amountPaisa, $date);

        return [
            'rate_id' => $vat['rate_id'] ?? null,
            'kind' => (string) ($vat['kind'] ?? 'none'),
            'percent' => (string) ($vat['percent'] ?? '0.00'),
            'vat_paisa' => max(0, (int) ($vat['vat_paisa'] ?? 0)),
        ];
    }

    /**
     * Contract 2: PriceBook::rate for one line, or null (no list price, or
     * the PriceLists module is missing).
     *
     * @return array{rate: string, rate_paisa: int, price_list_id: ?string, list_name: string, kind: string}|null
     */
    public static function listRate(Business $business, string $itemId, ?string $unitId, ?string $partyId, string $date): ?array
    {
        if (! class_exists(self::PRICE_BOOK)) {
            return null;
        }

        $rate = (self::PRICE_BOOK)::rate($business, $itemId, $unitId, $partyId, $date);

        return is_array($rate) ? $rate : null;
    }

    /** Contract 2: the JSON lookup the form calls on item, unit or customer change; null while it is missing. */
    public static function priceLookupUrl(): ?string
    {
        return Route::has('panel.price_lists.lookup') ? route('panel.price_lists.lookup') : null;
    }

    /** Is the M12.08 print layout there? Print pages need it (contract 1). */
    public static function hasPrintLayout(): bool
    {
        return view()->exists('print_templates::layouts.sheet');
    }
}
