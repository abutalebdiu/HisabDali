{{-- M18.07 The sums of a remit. Needs $sums. Added by hand (batch 16). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<dl class="max-w-sm space-y-1">
    @foreach (['expected', 'short', 'extra', 'handed', 'charge', 'net'] as $key)
        @if ($sums[$key] !== 0 || in_array($key, ['expected', 'handed', 'net'], true))<div @class(['flex justify-between gap-3', 'border-t border-gray-200 pt-1 font-semibold' => $key === 'net'])><dt>{{ __('cod_remit.sums.'.$key) }}</dt><dd>{{ in_array($key, ['short', 'charge'], true) ? '− ' : '' }}{{ $key === 'net' ? Money::signed($sums[$key]) : Money::show($sums[$key]) }}</dd></div>@endif
    @endforeach
</dl>
