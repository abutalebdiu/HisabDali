<?php

namespace App\Modules\Imports\Support;

/**
 * M26.10 Import settings from config('hisabdali.imports.*'), with the
 * batch-5 defaults below used until that block is added to
 * config/hisabdali.php (see the batch report, CONFIG). Code reads them only
 * through here. Added by hand.
 */
final class ImportSettings
{
    public const DEFAULTS = [
        // §7.10 file field: .xlsx or .csv (UTF-8), at most 5 MB, 1 to 5,000 data rows (OI-183, decided).
        'max_kb' => 5120,
        'max_rows' => 5000,
        'extensions' => ['csv', 'xlsx'],
        // Columns read from a file; more are refused (keeps a broken file from filling the table).
        'max_columns' => 40,
        // Characters kept from one cell.
        'max_cell_chars' => 500,
        // .xlsx guard: a part larger than this when unzipped is refused (zip bomb).
        'xlsx_max_part_bytes' => 52428800,
        // BR-M26.10-02 undo window (OI-183, decided) and the preview token's life (§7.10 preview_token).
        'undo_days' => 7,
        'preview_minutes' => 30,
        // §7.10: the uploaded file is deleted after this many days; the rows stay in import_rows.
        'file_keep_days' => 30,
        // Private disk and folder (like Documents): businesses/{business}/imports/{id}.{ext}.
        'disk' => 'local',
        'folder' => 'imports',
        // Lists.
        'per_page' => 25,
        'preview_per_page' => 100,
        // Reason typed on undo; it becomes the reason of each reversal (BR-POST-03 range).
        'undo_reason' => [10, 250],
        // Rows in the error summary at the top of the preview.
        'error_list_max' => 20,
        // Names listed in MSG-M26.10-03 before "…".
        'blocker_list_max' => 5,
        // Items: a new item gets this kind and category (product_categories.key).
        'new_item_type' => 'goods',
        'new_item_category' => 'other',
        // Parties: the account of an old due by side, and by role where it differs (Part 1 chart:
        // 1100 receivable, 2010 payable, 1110 advance to workers, 2020 wages payable).
        'party_accounts' => [
            'default' => ['receive' => '1100', 'pay' => '2010'],
            'worker' => ['receive' => '1110', 'pay' => '2020'],
        ],
        // Words read as a side (lower case, compared after trimming). পাবো = debit, দেবো = credit.
        'side_words' => [
            'receive' => ['পাবো', 'পাব', 'পাবে', 'পাওনা', 'আছে', 'debit', 'dr', 'receive', 'receivable', 'get', 'held'],
            'pay' => ['দেবো', 'দেব', 'দিবো', 'দেনা', 'credit', 'cr', 'pay', 'payable', 'owe'],
        ],
        // Extra role names read besides the party role labels in both languages.
        'role_words' => [
            'customer' => ['কাস্টমার', 'খদ্দের', 'গ্রাহক', 'buyer'],
            'supplier' => ['সাপ্লায়ার', 'মহাজন', 'vendor', 'seller'],
            'worker' => ['কামলা', 'মজুর', 'কর্মী', 'labour', 'labor'],
            'landlord' => ['জমিওয়ালা'],
            'lender' => ['পাওনাদার'],
            'borrower' => ['দেনাদার'],
        ],
        // Kinds with limits of their own (batch 12). Online products: each row makes a whole listing, and a description may be long.
        'kinds' => [
            'listings' => ['max_rows' => 200, 'max_cell_chars' => 5001],
        ],
        // Online products (batch 12): words read as a sale area and a return rule besides their labels in both languages.
        'scope_words' => [
            'pickup' => ['দোকান', 'দোকান থেকে', 'pickup only', 'shop'],
            'district' => ['জেলা', 'আমার জেলা', 'own district'],
            'division' => ['বিভাগ', 'আমার বিভাগ', 'own division'],
            'country' => ['দেশ', 'সারাদেশ', 'সব জায়গা', 'all', 'bangladesh', 'whole country'],
        ],
        'return_words' => [
            'none' => ['না', 'নেই', 'ফেরত নেই', 'no', 'no return'],
            'on_delivery' => ['হাতে পেয়ে', 'হাতে পাওয়ার সময়', 'on delivery'],
            'days_3' => ['৩', '৩ দিন', '3 days'],
            'days_7' => ['৭', '৭ দিন', '7 days'],
        ],
        // Extra header names matched to a column (besides the column labels in both languages and the key).
        'header_aliases' => [
            'items_opening_stock' => [
                'name' => ['পণ্য', 'পণ্যের নাম', 'মাল', 'item', 'product', 'item name'],
                'unit' => ['একক', 'মাপ', 'unit'],
                'qty' => ['পরিমাণ', 'মজুদ', 'স্টক', 'quantity', 'qty', 'stock'],
                'rate' => ['দাম', 'কেনা দাম', 'একক দাম', 'price', 'rate', 'cost', 'unit price'],
                'sell_price' => ['বিক্রির দাম', 'বিক্রয় মূল্য', 'sell price', 'sale price', 'mrp'],
            ],
            'parties_opening_dues' => [
                'name' => ['নাম', 'পার্টি', 'name', 'party'],
                'mobile' => ['মোবাইল', 'ফোন', 'মোবাইল নম্বর', 'mobile', 'phone'],
                'role' => ['ভূমিকা', 'ধরন', 'role', 'type'],
                'due' => ['বাকি', 'টাকা', 'পরিমাণ', 'due', 'amount', 'balance'],
                'side' => ['পাবো না দেবো', 'পাবো/দেবো', 'side', 'dr/cr'],
                'village' => ['গ্রাম', 'এলাকা', 'village', 'area'],
            ],
            'account_opening_balances' => [
                'account' => ['হিসাব', 'খাত', 'কোড', 'account', 'code', 'account code'],
                'amount' => ['টাকা', 'পরিমাণ', 'ব্যালেন্স', 'amount', 'balance'],
                'side' => ['পাবো না দেবো', 'আছে না দেবো', 'side', 'dr/cr'],
            ],
            'listings' => [
                'product' => ['পণ্য', 'পণ্যের নাম', 'কোড', 'পণ্যের কোড', 'বারকোড', 'item', 'product', 'code', 'sku', 'barcode'],
                'name' => ['অনলাইন নাম', 'title', 'online title'],
                'name_en' => ['ইংরেজি নাম', 'নাম ইংরেজি', 'name en', 'english title'],
                'category' => ['ক্যাটাগরি', 'ধরন', 'category'],
                'description' => ['বিবরণ', 'বর্ণনা', 'details'],
                'price' => ['দাম', 'বিক্রির দাম', 'মূল্য', 'price', 'sell price'],
                'min_order' => ['সর্বনিম্ন অর্ডার', 'কমপক্ষে', 'min order', 'moq'],
                'online_qty' => ['পরিমাণ', 'মজুদ', 'স্টক', 'quantity', 'qty', 'stock'],
                'sale_scope' => ['এলাকা', 'বিক্রির এলাকা', 'area', 'sale area'],
                'return_rule' => ['ফেরত', 'return', 'return policy'],
            ],
        ],
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.imports.'.$key) ?? data_get(self::DEFAULTS, $key);
    }

    /** max_rows or max_cell_chars of a kind: its own when it has one (kinds.<kind>), else the common one (batch 12). */
    public static function limit(string $key, ?string $kind = null): int
    {
        return (int) (($kind === null ? null : self::get('kinds.'.$kind.'.'.$key)) ?? self::get($key));
    }

    /** @return array{0: int, 1: int} */
    public static function range(string $key): array
    {
        $value = array_values((array) self::get($key));

        return [(int) ($value[0] ?? 0), (int) ($value[1] ?? 0)];
    }

    public static function maxBytes(): int
    {
        return (int) self::get('max_kb') * 1024;
    }
}
