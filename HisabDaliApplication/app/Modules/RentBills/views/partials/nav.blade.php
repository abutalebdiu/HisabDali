{{-- M55.03, M55.04 The pages of bills and money of tenants. Needs $at (bills, dues, receipts, charges, meters, report, settings) and $may. Added by hand (batch 34). --}}
@php $links = array_filter(['bills' => 'panel.rent_bills.index', 'dues' => 'panel.rent_dues.index', 'receipts' => 'panel.rent_bills.receipts', 'meters' => $may['bill_record'] ? 'panel.rent_charges.meters' : null, 'charges' => 'panel.rent_charges.index', 'report' => 'panel.rent_bills.report', 'settings' => $may['bill_manage'] ? 'panel.rent_bills.settings' : null]); @endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('rent_bills.title') }}">
    @foreach ($links as $key => $to)<a href="{{ route($to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('rent_bills.nav.'.$key) }}</a>@endforeach
</nav>
@error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
