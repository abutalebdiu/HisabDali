{{-- M47.03 Fees of marketplaces and of taking money out (/panel/free_wallets/fees?by=wallet|month|project). Needs what FreeWalletController::fees() gives. Added by hand (batch 29). --}}
@php use App\Modules\FreeMoney\Support\Fees; @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('free_money::partials.nav', ['at' => 'fees'])
    @php ob_start(); @endphp
        <div><label for="f_by" class="label">{{ __('free_money.fees.by') }}</label><select id="f_by" name="by" class="input">@foreach (Fees::BY as $one)<option value="{{ $one }}" @selected($by === $one)>{{ __('free_money.fees.bys.'.$one) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    @include('reports::partials.table', ['money' => true])
    <p class="help mt-3">{{ __('free_money.fees.note') }}</p>
</x-layouts.panel>
