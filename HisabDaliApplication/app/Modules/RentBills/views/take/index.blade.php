{{-- M55.03 What was taken from tenants in a month. Needs what TakeController::index gives. Added by hand (batch 34). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\RentBills\Support\Taking; use App\Modules\RentMoney\Support\RentBooks; use App\Support\Display; @endphp
<x-layouts.panel :title="__('rent_bills.receipts.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('rent_bills.receipts.title') }}</h1>@if ($may['bill_record'])<a href="{{ route('panel.rent_bills.take') }}" class="btn-primary">{{ __('rent_bills.take.title') }}</a>@endif</div>
    @include('rent_bills::partials.nav', ['at' => 'receipts'])
    @include('mess_money::partials.months', ['route' => 'panel.rent_bills.receipts'])
    @if ($vouchers->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('rent_bills.receipts.none') }}</p>@else
        <p class="mb-2 font-medium">{{ __('rent_bills.receipts.total') }}: {{ SheetList::sum((int) $vouchers->sum('total_paisa')) }}</p>
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($vouchers as $v)
            <li><a href="{{ route('panel.rent_bills.receipt', $v) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><strong class="text-emerald-800">{{ $units[RentBooks::key((string) $v->party_id, (string) $v->asset_id)] ?? '' }}</strong> {{ $v->party?->name }}<span class="block text-gray-600">{{ SheetList::date(Taking::day($v)) }} · {{ Display::digits((string) $v->number) }} · {{ $v->lines->first()?->account?->label() }}</span></span><strong class="shrink-0 tabular-nums">{{ SheetList::sum((int) $v->total_paisa) }}</strong></a></li>
        @endforeach</ul>@endif
</x-layouts.panel>
