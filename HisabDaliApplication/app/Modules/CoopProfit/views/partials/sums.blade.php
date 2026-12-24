{{-- M49.05 Where the profit goes, in figures. Needs $sums (profit, reserve, bad, dev, other, losses, members), $share. Added by hand (batch 31). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<dl class="text-sm">
    @foreach (['profit', 'reserve', 'bad', 'dev', 'other', 'losses', 'members'] as $k)
        @continue($sums[$k] === 0 && ! in_array($k, ['profit', 'members'], true))
        <div @class(['flex justify-between gap-3 py-1.5', 'border-t border-gray-200 font-semibold' => $k === 'members', 'font-semibold' => $k === 'profit'])><dt>{{ __('coop_profit.parts.'.$k) }}@if ($k === 'other' && $share->other_name): {{ $share->other_name }}@endif</dt><dd class="whitespace-nowrap tabular-nums">{{ Money::show($sums[$k]) }}</dd></div>
    @endforeach
</dl>
