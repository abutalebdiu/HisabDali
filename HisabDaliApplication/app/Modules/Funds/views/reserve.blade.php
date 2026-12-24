{{-- M50.04 The reserve fund for the committee (/panel/funds/reserve). Needs what ReserveFundController gives. Added by hand (batch 31). --}}
@php use App\Modules\Funds\Models\Fund; use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('funds.reserve.'.$k, $v); @endphp
<x-layouts.panel :title="$fund?->name ?? __('funds.nav.reserve')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $fund?->name ?? __('funds.nav.reserve') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @include('funds::partials.nav', ['at' => 'reserve'])
    @if ($fund === null)
        <div class="card max-w-2xl"><p class="text-gray-700">{{ $w('none') }}</p>@if ($may)<a href="{{ route('panel.funds.create', ['kind' => Fund::RESERVE]) }}" class="btn-primary mt-3">+ {{ __('funds.new') }}</a>@endif</div>
    @else
        @if ($funds->count() > 1)<p class="mb-3 flex flex-wrap gap-3 text-sm">@foreach ($funds as $f)<a href="{{ route('panel.funds.reserve', ['fund' => $f->getKey()]) }}" @class(['underline', 'font-semibold' => $f->is($fund)])>{{ $f->name }}</a>@endforeach</p>@endif
        <section class="card max-w-3xl">
            <p class="text-sm text-gray-600">{{ $w('holds') }}</p><p class="text-3xl font-semibold tabular-nums">{{ Money::signed($has) }}</p>
            @if ($fund->target_paisa)@php $far = min(100, intdiv($got * 100, $fund->target_paisa)); @endphp
                <div class="mt-2 h-2 rounded-full bg-gray-100" aria-hidden="true"><div class="h-2 rounded-full bg-emerald-600" style="width: {{ $far }}%"></div></div>
                <p class="mt-1 text-sm text-gray-600">{{ __('funds.target', ['target' => Money::show($fund->target_paisa), 'got' => Money::show($got), 'percent' => Display::number($far)]) }}</p>@endif
            @if ($fund->closed)<p class="mt-1 text-sm text-gray-600">{{ __('funds.is_closed') }}</p>@endif
            <p class="mt-3 flex flex-wrap gap-2"><a href="{{ route('panel.funds.show', $fund) }}" class="btn-secondary">{{ $w('entries') }}</a><a href="{{ route('panel.funds.reserve', ['fund' => $fund->getKey(), 'paper' => 1]) }}" class="btn-secondary">{{ $w('print') }}</a></p>
        </section>
        <div class="max-w-3xl">@include('funds::partials.reserve_tables', ['table' => 'card w-full !p-0 text-sm'])</div>
    @endif
</x-layouts.panel>
