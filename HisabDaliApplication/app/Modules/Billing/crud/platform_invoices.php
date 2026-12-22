<?php

// M32.03 Platform invoice: HisabDali's own bill to a business owner, with VAT
// and payment history; M24.11 the admin's list, dues and actions on it.
// Generated with: php artisan hisab:crud platform_invoices (by /tmp/w/gen.php
// in the build box, same builder and stubs).
// Hand-added after generating (keep when regenerating): no add, edit or
// delete (App\Modules\Billing\Support\PlatformInvoices makes and changes the
// rows; an issued invoice never changes, it is paid or cancelled with a
// reason); amounts in paisa; lines per business in platform_invoice_lines;
// the seller's and buyer's details copied onto the invoice; tabs open /
// overdue / paid / cancelled; the owner's own pages under
// /panel/subscription/invoices.

return [
    'model' => 'PlatformInvoice',
    'table' => 'platform_invoices',
    'route' => 'platform_invoices',
    'area' => 'admin',
    'module' => 'M32.03',
    'permission' => 'admin.billing.invoice',
    'order_by' => ['issued_on' => 'desc'],

    'fields' => [
        'number' => ['type' => 'text', 'max' => 20, 'required' => true, 'unique' => true, 'searchable' => true, 'form' => false],
        'owner_id' => ['type' => 'relation', 'model' => 'User', 'table' => 'users', 'required' => true, 'form' => false],
        'mode' => ['type' => 'select', 'options' => ['per_owner', 'per_business'], 'required' => true, 'default' => 'per_owner', 'form' => false, 'list' => false],
        'issued_on' => ['type' => 'plan_date', 'required' => true, 'form' => false],
        'due_on' => ['type' => 'plan_date', 'required' => true, 'form' => false],
        'total' => ['type' => 'money_or_zero', 'required' => true, 'form' => false],
        'status' => ['type' => 'select', 'options' => ['issued', 'paid', 'cancelled'], 'required' => true, 'default' => 'issued', 'form' => false],
        'cancel_reason' => ['type' => 'text', 'max' => 200, 'required' => false, 'list' => false],
    ],

    'labels' => [
        'bn' => [
            'title' => 'ফি-র ইনভয়েস',
            'singular' => 'ইনভয়েস',
            'fields' => ['number' => 'নম্বর', 'owner_id' => 'মালিক', 'mode' => 'ধরন', 'issued_on' => 'তারিখ', 'due_on' => 'শেষ দিন', 'total' => 'মোট', 'status' => 'অবস্থা', 'cancel_reason' => 'বাতিলের কারণ'],
            'options' => ['mode' => ['per_owner' => 'সব ব্যবসা মিলিয়ে', 'per_business' => 'একটা ব্যবসার'], 'status' => ['issued' => 'টাকা বাকি', 'paid' => 'পরিশোধ', 'cancelled' => 'বাতিল']],
        ],
        'en' => [
            'title' => 'Fee invoices',
            'singular' => 'Invoice',
            'fields' => ['number' => 'Number', 'owner_id' => 'Owner', 'mode' => 'Kind', 'issued_on' => 'Date', 'due_on' => 'Due on', 'total' => 'Total', 'status' => 'Status', 'cancel_reason' => 'Reason for cancelling'],
            'options' => ['mode' => ['per_owner' => 'All businesses together', 'per_business' => 'One business'], 'status' => ['issued' => 'Unpaid', 'paid' => 'Paid', 'cancelled' => 'Cancelled']],
        ],
    ],

    'examples' => [
        ['cancel_reason' => 'ভুল প্ল্যানে তৈরি'],
        ['cancel_reason' => 'ব্যবসা বন্ধ'],
    ],

    'menu' => false,
];
