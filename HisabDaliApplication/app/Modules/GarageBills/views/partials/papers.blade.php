{{-- M84.03 What was paid and given back for a job. Needs $papers (JobMoney::papers). Added by hand (batch 47). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
@if ($papers->isNotEmpty())<section class="card text-sm"><h2 class="font-semibold">{{ __('garage_bills.show.papers') }}</h2><ul class="mt-1 divide-y divide-gray-100">
    @foreach ($papers as $paper)<li @class(['flex justify-between gap-3 py-2', 'text-gray-500 line-through' => $paper->status !== 'posted'])><span>{{ Display::date($paper->voucher_date) }} · {{ __($paper->voucher_type === 'collection' ? 'garage_bills.money.in' : 'garage_bills.money.out') }}@if ($paper->status !== 'posted') ({{ __('garage_bills.money.gone') }})@endif</span><span>{{ $paper->voucher_type === 'collection' ? '' : '- ' }}{{ Money::show((int) $paper->total_paisa) }}</span></li>@endforeach
</ul></section>@endif
