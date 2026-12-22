{{--
    Row actions of a dues row (PG-W17 step 4), each only when its screen
    exists and the user holds its key: "টাকা পেলাম" on a customer row,
    "টাকা দিলাম" on a supplier row, "মজুরি দিন" on a wages row, the loan
    screens on a loans row. Expects $row.
--}}
@php
    $action = match ($row['group']) {
        'customer' => ['panel.collections.create', 'core.sales.collection.create', ['party' => $row['party_id']], 'dues.actions.collect'],
        'supplier' => ['panel.supplier_payments.create', 'core.purchase.supplier_payment.create', ['party' => $row['party_id']], 'dues.actions.pay'],
        'wages' => ['panel.wage_payments.create', 'agri.labor.wage.pay', ['worker' => $row['party_id']], 'dues.actions.wages'],
        'loans' => ($row['account_code'] ?? null) === '2120' ? ['panel.instalments.index', 'core.ledger.instalment.view', ['tab' => 'bought'], 'instalments.title'] : ['panel.loans.index', 'core.ledger.loan.view', [], 'dues.actions.loans'],
        default => null,
    };
@endphp
@if ($action && Route::has($action[0]) && \App\Support\Access\Access::allows($action[1]))
    <a href="{{ route($action[0], $action[2]) }}" class="btn-link !px-0 text-sm">{{ __($action[3]) }}</a>
@endif
