<?php

// M14.06 What the phone syncs of the shop (M25.05 manifest, read by App\Modules\Sync\Support\SyncEntities).
// Written by hand (batch 10).
//  - pos_bill: push only. A bill made without internet, by the counter page in the browser or by the phone
//    app; the saved voucher itself comes back with the entity "voucher" of the Sync module.
//  - pos_outlet: pull only. The shops, so the phone knows where a bill belongs.
// Prices, items and customers for selling without internet: GET /panel/pos/{outlet}/catalogue (OFFLINE.md).

use App\Models\Voucher;
use App\Modules\Pos\Models\Outlet;
use App\Modules\Pos\Support\PosBillWriter;

return [
    'entities' => [
        'pos_bill' => [
            'model' => Voucher::class,
            'module_key' => 'commerce.pos',
            'pull' => false,
            'writer' => PosBillWriter::class,
            'actions' => ['create' => 'commerce.pos.sale.create'],
            'tier' => 3,
        ],
        'pos_outlet' => [
            'model' => Outlet::class,
            'module_key' => 'commerce.pos',
            'view' => 'commerce.pos.sale.create',
            'columns' => ['id', 'business_id', 'name', 'address', 'phone', 'stock_location_id', 'payment_account_id', 'price_list_id', 'price_kind', 'receipt_paper', 'status', 'updated_at'],
            'tier' => 1,
        ],
    ],
];
