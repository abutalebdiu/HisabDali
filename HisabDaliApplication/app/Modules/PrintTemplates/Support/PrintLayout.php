<?php

namespace App\Modules\PrintTemplates\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\PrintTemplates\Models\PrintTemplate;
use App\Modules\Sales\Support\SalesSettings;
use App\Support\Display;

/**
 * M12.08 What a printed page needs from the business's print template
 * (batch 9 contract 1). Every print page (memo, invoice, quotation,
 * challan, receipt, tax invoice) asks PrintLayout::for() and passes the
 * array to the Blade layout print_templates::layouts.sheet. When the
 * business has no template it falls back to the business profile and the
 * defaults in PrintTemplateSettings. Added by hand.
 *
 * Which template: the one asked for by id (active, this business), else
 * the default for the document, else the default for "all", else any
 * active template for the document, else none.
 */
final class PrintLayout
{
    private const BN = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];

    /**
     * @return array{template_id: ?string, doc_type: string, paper: string, language: string, business_name: string,
     *     address: string, phone: string, tin: string, bin: string, logo_url: ?string, show_logo: bool,
     *     header_text: string, footer_text: string, signatures: list<string>, show_signature: bool}
     */
    public static function for(Business $business, string $docType, ?string $templateId = null, ?string $paper = null): array
    {
        $template = self::template($business, $docType, $templateId);

        return self::build($business, $docType, $template, $paper);
    }

    /** The template a document would use (null when the business has none). */
    public static function template(Business $business, string $docType, ?string $templateId = null): ?PrintTemplate
    {
        $base = fn () => PrintTemplate::query()->withoutGlobalScope('business')
            ->where('business_id', $business->getKey())->where('active', true);

        if ($templateId !== null && $templateId !== '') {
            $found = $base()->whereKey($templateId)->first();

            if ($found && in_array($found->doc_type, ['all', $docType], true)) {
                return $found;
            }
        }

        return $base()->where('doc_type', $docType)->where('is_default', true)->first()
            ?? $base()->where('doc_type', 'all')->where('is_default', true)->first()
            ?? $base()->where('doc_type', $docType)->orderBy('name')->first()
            ?? $base()->where('doc_type', 'all')->orderBy('name')->first();
    }

    /** The layout array from one template (or none), used by for() and by the preview page. */
    public static function build(Business $business, string $docType, ?PrintTemplate $template, ?string $paper = null): array
    {
        $language = $template?->language
            ?? (in_array($business->setting('document_language'), PrintTemplateSettings::LANGUAGES, true) ? (string) $business->setting('document_language') : 'bn');

        $signatures = $template
            ? self::lines((string) $template->signature_labels)
            : (array) (PrintTemplateSettings::get('default_signatures.'.$language) ?? []);

        $showSignature = $template
            ? (bool) $template->show_signature && $signatures !== []
            : in_array($docType, (array) PrintTemplateSettings::get('signature_doc_types'), true);

        $paper = in_array($paper, PrintTemplateSettings::PAPERS, true)
            ? $paper
            : ($template?->paper ?? (string) (PrintTemplateSettings::get('default_paper.'.$docType) ?? 'a4'));

        $settings = (array) ($business->settings ?? []);
        $logo = $template ? PrintLogo::dataUri($template) : null;

        return [
            'template_id' => $template ? (string) $template->getKey() : null,
            'doc_type' => $docType,
            'paper' => $paper,
            'language' => $language,
            'business_name' => self::text($template?->business_name) ?: (string) $business->name,
            'address' => self::text($template?->address) ?: (string) ($business->address ?? ''),
            'phone' => self::text($template?->phone) ?: self::businessPhone($business),
            'tin' => self::text($template?->tin) ?: self::text($settings['tin'] ?? null),
            'bin' => self::text($template?->bin) ?: self::text($settings['bin'] ?? null),
            'logo_url' => $logo,
            'show_logo' => $logo !== null && (bool) $template?->show_logo,
            'header_text' => self::text($template?->header_text),
            'footer_text' => self::text($template?->footer_text),
            'signatures' => array_values($signatures),
            'show_signature' => $showSignature,
        ];
    }

    /** The value with Bangla digits when the layout is in Bangla, else as it is. */
    public static function num(array $layout, string|int|float $value): string
    {
        $value = (string) $value;

        return ($layout['language'] ?? 'bn') === 'bn' ? strtr($value, self::BN) : $value;
    }

    /** A flat, room or number plate as it was typed: "A2" keeps its own digits (Display::code, batch 51). */
    public static function code(array $layout, mixed $value): string
    {
        return Display::code($value, fn (string $plain): string => self::num($layout, $plain));
    }

    /** Money from paisa, South Asian grouping, taka sign, in the layout's digits. */
    public static function money(array $layout, int $paisa): string
    {
        $fixed = number_format(abs($paisa) / 100, 2, '.', '');
        [$whole, $fraction] = explode('.', $fixed);
        $last3 = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        $grouped = $rest === '' ? $last3 : preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;

        return ($paisa < 0 ? '-' : '').'৳'.self::num($layout, $grouped.'.'.$fraction);
    }

    /** A date as d/m/Y in the layout's digits. */
    public static function date(array $layout, mixed $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        $value = $date instanceof \DateTimeInterface ? $date : new \DateTimeImmutable((string) $date);

        return self::num($layout, $value->format('d/m/Y'));
    }

    /** One label per non-empty line, trimmed, at most max_signatures. */
    public static function lines(string $text): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), fn ($l) => $l !== ''));

        return array_slice($lines, 0, (int) PrintTemplateSettings::get('max_signatures'));
    }

    private static function businessPhone(Business $business): string
    {
        $phone = SalesSettings::memo($business, 'phone');

        if ($phone) {
            return (string) $phone;
        }

        $owner = $business->owner_id ? User::query()->find($business->owner_id) : null;

        return (string) ($owner?->mobile ?? '');
    }

    private static function text(mixed $value): string
    {
        return trim((string) ($value ?? ''));
    }
}
