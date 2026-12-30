{{-- M81.16 What a membership saved, also when that is less than it cost. Needs $membership and $saved (MemberSavings::sum). Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $gap = (int) $membership->total_paisa - $saved['sum']; @endphp
<section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" id="saved">
    <h2 class="font-semibold text-gray-900">{{ __('service_members.saved.title') }}</h2>
    <p class="mt-1 text-2xl font-bold text-gray-900">{{ Money::show($saved['sum']) }}</p>
    <p class="mt-1 text-sm text-gray-700">{{ $saved['bills'] === 0 ? __('service_members.saved.none') : __('service_members.saved.from', ['count' => Display::number($saved['bills'])]) }}
        @if ($saved['sum'] > 0) {{ __('service_members.saved.parts', ['less' => Money::show($saved['less']), 'fee' => Money::show($saved['fee'])]) }}@endif</p>
    <p class="mt-1 text-sm text-gray-700">{{ __('service_members.saved.'.($gap > 0 ? 'less' : ($gap === 0 ? 'even' : 'more')), ['price' => $membership->totalText(), 'gap' => Money::show(abs($gap))]) }}</p>
</section>
