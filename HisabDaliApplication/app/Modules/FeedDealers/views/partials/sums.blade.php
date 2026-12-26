{{-- M57.06 The accounts with one dealer and what is left. Needs $sums (Dealers::shown). Added by hand (batch 35). --}}
@php use App\Modules\Ledger\Support\Money; $left = $sums['left']; @endphp
<dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-4">
    @foreach (['goods', 'dadon', 'owes_us'] as $part)
        @if ($sums[$part] !== null)<div><dt class="text-gray-600">{{ __('feed_dealers.'.($sums[$part] < 0 ? 'ahead.' : 'parts.').$part) }}</dt><dd class="font-medium">{{ Money::show(abs($sums[$part])) }}</dd></div>@endif
    @endforeach
    <div><dt class="text-gray-600">{{ __($left === 0 ? 'feed_dealers.even' : ($left > 0 ? 'feed_dealers.left.we' : 'feed_dealers.left.they')) }}</dt><dd @class(['text-lg font-semibold', 'text-red-700' => $left > 0, 'text-emerald-700' => $left < 0])>{{ Money::show(abs($left)) }}</dd></div>
</dl>
