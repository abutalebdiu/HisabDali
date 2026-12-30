<?php

namespace App\Modules\PrintTemplates\Support;

/**
 * Limits and defaults of M12.08 Print templates. Each value is read as
 * config('hisabdali.print_templates.<key>') first and falls back to
 * DEFAULTS, so the lead can copy DEFAULTS into config/hisabdali.php
 * ("print_templates" block). A business's own choices are its templates
 * (table print_templates). Added by hand.
 */
final class PrintTemplateSettings
{
    public const DOC_TYPES = ['invoice', 'memo', 'receipt', 'quotation', 'challan', 'tax_invoice'];

    public const PAPERS = ['a4', 'a5', 'thermal80', 'thermal58']; // the narrow roll: batch 46 (M83.03), only for receipts, no template has it

    public const LANGUAGES = ['bn', 'en'];

    public const DEFAULTS = [
        'per_page' => 20,
        // Templates one business can keep.
        'max_per_business' => 20,
        // Signature lines on one template.
        'max_signatures' => 4,
        'signature_label_max' => 40,
        // Paper when the business has no template for that document [default to confirm].
        'default_paper' => [
            'invoice' => 'a4',
            'memo' => 'thermal80',
            'receipt' => 'thermal80',
            'quotation' => 'a4',
            'challan' => 'a4',
            'tax_invoice' => 'a4',
        ],
        // Signature lines when the business has no template [default to confirm].
        'default_signatures' => [
            'bn' => ['গ্রহীতার সই', 'বিক্রেতার সই'],
            'en' => ["Receiver's signature", "Seller's signature"],
        ],
        // Documents that show signature lines when there is no template (a small receipt has none).
        'signature_doc_types' => ['invoice', 'quotation', 'challan', 'tax_invoice'],
        // Logo upload: kept on the private disk, drawn inline (data URI) so a
        // print page and a shared signed link both show it without a file route.
        'logo' => [
            'disk' => 'local',
            'max_kb' => 300,
            'mimes' => ['png', 'jpg', 'jpeg', 'webp'],
            // Shown height on paper (mm); thermal receipts use the smaller one.
            'height_mm' => 18,
            'thermal_height_mm' => 12,
        ],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.print_templates.'.$key, data_get(self::DEFAULTS, $key));
    }
}
