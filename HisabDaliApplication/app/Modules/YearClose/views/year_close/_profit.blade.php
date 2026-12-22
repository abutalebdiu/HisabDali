{{-- M13.20 Profit or loss in words. Needs $paisa. Added by hand (batch 21). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
@if ($paisa === 0)<span class="text-gray-700">{{ __('year_close.fields.none') }}</span>
@else<span @class(['text-emerald-700' => $paisa > 0, 'text-red-700' => $paisa < 0])>{{ __('year_close.fields.'.($paisa > 0 ? 'profit' : 'loss')) }} <b>{{ Money::show($paisa) }}</b></span>@endif
