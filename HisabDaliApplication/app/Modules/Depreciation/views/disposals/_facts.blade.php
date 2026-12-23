{{-- M33.05 What selling or giving up does to the books. Needs $facts [key => paisa], $gain. Added by hand (batch 25). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach ($facts as $key => $paisa)<li class="flex justify-between gap-3 py-1.5"><span>{{ __('depreciation.sell.'.$key) }}</span><span class="whitespace-nowrap">{{ Money::show($paisa) }}</span></li>@endforeach
    <li @class(['flex justify-between gap-3 py-1.5 font-semibold', 'text-red-700' => $gain < 0, 'text-emerald-700' => $gain > 0])><span>{{ __('depreciation.sell.'.($gain < 0 ? 'loss' : 'gain')) }}</span><span class="whitespace-nowrap">{{ Money::show($gain) }}</span></li>
</ul>
