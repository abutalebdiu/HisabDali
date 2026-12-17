<?php

// M12.07 Quotation, estimate and sales order (কোটেশন, এস্টিমেট ও বিক্রির অর্ডার) of one
// business (Plan v4.3 M12.07; pages /panel/quotations). Business panel, trade area.
// Every business type uses it (M46.02 and M64.05 reuse it later).
// Generated with: php artisan hisab:crud quotations. Hand-added after generating
// (keep when regenerating; do not run with --force): item lines in quotation_lines
// (item, unit, qty, rate prefilled from the M12.06 price list, line and bill
// discount, estimated VAT when M13.18 VAT is on), numbers QT-/SO- per business,
// statuses draft → sent → accepted / rejected / expired → ordered → invoiced
// (part_invoiced while lines are left) / cancelled, print and signed share link
// (M12.08 print layout), SMS through the business SMS balance after a preview,
// advance on an order as a collection voucher, "make invoice" through
// SalesService::createSale with the remaining quantities, owner settings
// (valid days, terms) in businesses.settings. No delete: cancel with a reason.

return [
    'model' => 'Quotation',
    'table' => 'quotations',
    'route' => 'quotations',
    'area' => 'panel',
    'scope' => 'business',
    'module' => 'M12.07',
    'permission' => 'core.sales.quotation',
    'order_by' => ['quote_date' => 'desc'],

    'fields' => [
        'number' => ['type' => 'code', 'max' => 30, 'form' => false, 'searchable' => true],
        'doc_kind' => ['type' => 'select', 'options' => ['quotation', 'estimate'], 'required' => true, 'default' => 'quotation'],
        'party_id' => ['type' => 'relation', 'model' => 'Party', 'table' => 'parties', 'label' => 'name'],
        'prospect_name' => ['type' => 'name', 'searchable' => true, 'list' => false],
        'prospect_mobile' => ['type' => 'mobile', 'searchable' => true, 'list' => false],
        'quote_date' => ['type' => 'date', 'required' => true],
        'valid_until' => ['type' => 'plan_date', 'required' => true],
        'status' => ['type' => 'select', 'options' => ['draft', 'sent', 'accepted', 'rejected', 'expired', 'ordered', 'part_invoiced', 'invoiced', 'cancelled'], 'required' => true, 'default' => 'draft', 'form' => false],
        'notes' => ['type' => 'longtext', 'max' => 500, 'list' => false],
        'terms' => ['type' => 'longtext', 'max' => 1000, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'কোটেশন ও অর্ডার',
            'singular' => 'কোটেশন',
            'fields' => [
                'number' => 'নম্বর',
                'doc_kind' => 'ধরন',
                'party_id' => 'গ্রাহক',
                'prospect_name' => 'নতুন গ্রাহকের নাম',
                'prospect_mobile' => 'নতুন গ্রাহকের মোবাইল',
                'quote_date' => 'তারিখ',
                'valid_until' => 'মেয়াদ (যতদিন পর্যন্ত)',
                'status' => 'অবস্থা',
                'notes' => 'নোট',
                'terms' => 'শর্ত',
            ],
            'options' => [
                'doc_kind' => ['quotation' => 'কোটেশন (দামের প্রস্তাব)', 'estimate' => 'এস্টিমেট (আনুমানিক খরচ)'],
                'status' => [
                    'draft' => 'খসড়া', 'sent' => 'পাঠানো হয়েছে', 'accepted' => 'গ্রাহক রাজি', 'rejected' => 'গ্রাহক রাজি নন',
                    'expired' => 'মেয়াদ শেষ', 'ordered' => 'অর্ডার', 'part_invoiced' => 'আংশিক বিক্রি হয়েছে',
                    'invoiced' => 'পুরো বিক্রি হয়েছে', 'cancelled' => 'বাতিল',
                ],
            ],
        ],
        'en' => [
            'title' => 'Quotations and orders',
            'singular' => 'Quotation',
            'fields' => [
                'number' => 'Number',
                'doc_kind' => 'Kind',
                'party_id' => 'Customer',
                'prospect_name' => 'New customer name',
                'prospect_mobile' => 'New customer mobile',
                'quote_date' => 'Date',
                'valid_until' => 'Valid until',
                'status' => 'Status',
                'notes' => 'Note',
                'terms' => 'Terms',
            ],
            'options' => [
                'doc_kind' => ['quotation' => 'Quotation (price offer)', 'estimate' => 'Estimate (likely cost)'],
                'status' => [
                    'draft' => 'Draft', 'sent' => 'Sent', 'accepted' => 'Accepted', 'rejected' => 'Rejected',
                    'expired' => 'Expired', 'ordered' => 'Order', 'part_invoiced' => 'Partly invoiced',
                    'invoiced' => 'Fully invoiced', 'cancelled' => 'Cancelled',
                ],
            ],
        ],
    ],
    'examples' => [
        ['doc_kind' => 'quotation', 'prospect_name' => 'রহিম স্টোর', 'prospect_mobile' => '01712345678', 'quote_date' => '2026-12-10', 'valid_until' => '2026-12-25'],
        ['doc_kind' => 'estimate', 'prospect_name' => 'Karim Traders', 'prospect_mobile' => '01812345678', 'quote_date' => '2026-12-11', 'valid_until' => '2026-12-26'],
    ],

    'menu' => false, // PanelMenu links "কোটেশন" and "বিক্রির অর্ডার" in the trade group (wiring B)
];
