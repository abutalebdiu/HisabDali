{{-- M82.04 The markets of a time, the newest first (/panel/rest_market). Needs $markets, $period, $total, $today, $record, $low. Added by hand (batch 46). --}}
@php use App\Models\VoucherLine; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('rest_market.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('rest_market.title') }}</h1>
        @if ($record)<a href="{{ route('panel.rest_market.create') }}" class="btn-primary !py-3">{{ __('rest_market.new') }}</a>@endif</div>
    <div class="mb-3 flex flex-wrap gap-2 text-sm">
        <a href="{{ route('panel.rest_market.list') }}" class="btn-secondary">{{ __('rest_market.list.title') }}@if ($low > 0) <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800">{{ __('rest_market.list.low_n', ['n' => Display::number($low)]) }}</span>@endif</a>
        <a href="{{ route('panel.rest_market.report') }}" class="btn-secondary">{{ __('rest_market.report.link') }}</a>
        @if (Route::has('panel.rest_waste.index'))<a href="{{ route('panel.rest_waste.index') }}" class="btn-secondary">{{ __('rest_waste.title') }}</a>@endif
    </div>
    <div class="mb-3 grid max-w-xl grid-cols-2 gap-2">
        <p class="card !p-3"><span class="block text-sm text-gray-600">{{ __('rest_market.today') }}</span><span class="text-lg font-semibold">{{ Money::show($today) }}</span></p>
        <p class="card !p-3"><span class="block text-sm text-gray-600">{{ $period->label() }}</span><span class="text-lg font-semibold">{{ Money::show($total) }}</span></p>
    </div>
    @include('bake_goods::partials.period', ['url' => route('panel.rest_market.index'), 'keep' => []])
    @forelse ($markets as $m)
        @php $lines = $m->purchase?->lines->where('line_kind', VoucherLine::ITEM)->pluck('description')->concat($m->expense?->lines->where('line_kind', VoucherLine::ACCOUNT)->pluck('description') ?? []) ?? $m->expense->lines->where('line_kind', VoucherLine::ACCOUNT)->pluck('description'); @endphp
        <a href="{{ route('panel.rest_market.show', $m) }}" class="card mb-2 block max-w-3xl !p-3 hover:border-emerald-300">
            <span class="flex flex-wrap items-baseline justify-between gap-2"><span class="font-medium">{{ Display::date($m->day) }}</span><span @class(['font-semibold', 'text-gray-400 line-through' => ! $m->stands()])>{{ Money::show($m->total()) }}</span></span>
            <span class="block text-sm text-gray-600">{{ $lines->take(5)->implode(', ') }}@if ($lines->count() > 5) {{ __('rest_market.more', ['n' => Display::number($lines->count() - 5)]) }}@endif</span>
            <span class="flex flex-wrap gap-2 text-sm text-gray-500">@if ($who = ($m->purchase ?? $m->expense)->party?->name ?? $m->seller)<span>{{ $who }}</span>@endif @if ($m->bought_by)<span>{{ __('rest_market.by', ['name' => $m->bought_by]) }}</span>@endif
                @if (! $m->stands())<span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">{{ __('rest_market.undone') }}</span>@elseif ($m->owed() > 0)<span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800">{{ __('rest_market.owed', ['sum' => Money::show($m->owed())]) }}</span>@endif</span>
        </a>
    @empty
        <p class="card max-w-3xl text-gray-600">{{ __('rest_market.none') }}</p>
    @endforelse
    {{ $markets->links() }}
</x-layouts.panel>
