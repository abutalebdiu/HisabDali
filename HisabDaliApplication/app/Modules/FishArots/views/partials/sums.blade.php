{{-- M85.04 The accounts with one arotdar and what is left. Needs $sums (Dealers::shown). Added by hand (batch 47). --}}
@php use App\Modules\Ledger\Support\Money; $left = -$sums['left']; @endphp
<dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-4">
    @foreach (['owes_us', 'dadon', 'goods'] as $part)
        @if ($sums[$part] !== null && ($part !== 'goods' || $sums[$part] !== 0))<div><dt class="text-gray-600">{{ __('fish_arots.'.($sums[$part] < 0 ? 'ahead.' : 'parts.').$part) }}</dt><dd class="font-medium">{{ Money::show(abs($sums[$part])) }}</dd></div>@endif
    @endforeach
    <div><dt class="text-gray-600">{{ __($left === 0 ? 'fish_arots.even' : ($left > 0 ? 'fish_arots.left.they' : 'fish_arots.left.we')) }}</dt><dd @class(['text-lg font-semibold', 'text-red-700' => $left < 0, 'text-emerald-700' => $left > 0])>{{ Money::show(abs($left)) }}</dd></div>
</dl>
