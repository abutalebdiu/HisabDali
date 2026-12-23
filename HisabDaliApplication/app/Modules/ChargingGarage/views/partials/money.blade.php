{{-- M40.04 The voucher of a night or a month, what is owed now, and what can be done. Needs $row (ChargingLog or ChargingBill), $owes, $receipt (url). Added by hand (batch 26). --}}
@php use App\Modules\ChargingGarage\Support\Words; use App\Modules\Ledger\Support\Money; use App\Modules\Vouchers\Support\VoucherAccess; use App\Support\Access\Access; @endphp
<section class="card mb-4 max-w-2xl text-sm" aria-label="{{ __('charging.fields.amount') }}">
    <p class="flex justify-between gap-3 text-base"><strong>{{ Money::show($row->amount_paisa) }}</strong><span @class(['text-emerald-700' => $row->duePaisa() === 0, 'text-amber-800' => $row->duePaisa() > 0])>{{ Words::paid($row) }}</span></p>
    @if ($row->voucher)<p class="mt-1 text-gray-600">{{ __('charging.in_books') }} @if (VoucherAccess::canView('charge_bill'))<a href="{{ route('panel.vouchers.show', $row->voucher) }}" class="underline">{{ $row->voucher->number }}</a>@else{{ $row->voucher->number }}@endif</p>@endif
    @if ($owes !== null && $owes !== 0)<p @class(['mt-1', 'text-amber-800' => $owes > 0, 'text-gray-600' => $owes < 0])>{{ __($owes > 0 ? 'charging.owes_now' : 'charging.ahead_now', ['name' => $row->party->name, 'amount' => Money::show(abs($owes))]) }}</p>@endif
    <p class="mt-3 flex flex-wrap gap-2">
        @if ($row->voucher)<a href="{{ $receipt }}" class="btn-secondary !py-1.5" target="_blank" rel="noopener">{{ __('charging.receipt.title') }}</a>@endif
        @if ($owes > 0 && Access::allows('core.sales.collection.create'))<a href="{{ route('panel.collections.create', ['party' => $row->party_id]) }}" class="btn-primary !py-1.5">{{ __('charging.dues.take') }}</a>@endif
        @if ($row->party_id && Access::allows('core.party.party.view'))<a href="{{ route('panel.parties.show', $row->party_id) }}" class="btn-link">{{ __('charging.statement') }}</a>@endif
    </p>
</section>
