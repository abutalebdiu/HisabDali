{{--
    M33.05 Under the sums of one asset: what it lost in value, and the gain or
    loss when it was sold; shown only when there is any. Needs $totals (the
    sums before it) and $wear (ProfitService::wear). Added by hand (batch 25).
--}}
@php use App\Modules\ProfitLoss\Support\ProfitFormat; @endphp
@if ($wear['depreciation'] !== 0 || $wear['loss'] !== 0 || $wear['gain'] !== 0)
    <dl class="card !p-4 mb-4 space-y-1 text-sm">
        <div class="flex justify-between gap-3"><dt>{{ __('profit_loss.asset.wear.before') }}</dt><dd class="font-medium">{{ ProfitFormat::money($totals['profit']) }}</dd></div>
        @foreach (['depreciation' => -$wear['depreciation'], 'loss' => -$wear['loss'], 'gain' => $wear['gain']] as $key => $paisa)
            @if ($paisa !== 0)<div class="flex justify-between gap-3 text-gray-700"><dt>{{ __('profit_loss.asset.wear.'.$key) }}</dt><dd>{{ ProfitFormat::money($paisa) }}</dd></div>@endif
        @endforeach
        @php $after = $totals['profit'] - $wear['depreciation'] - $wear['sale']; @endphp
        <div class="flex justify-between gap-3 border-t border-gray-200 pt-1 font-semibold"><dt>{{ __('profit_loss.asset.wear.after') }}</dt><dd @class(['text-red-700' => $after < 0, 'text-emerald-700' => $after >= 0])>{{ ProfitFormat::money($after) }}</dd></div>
    </dl>
@endif
