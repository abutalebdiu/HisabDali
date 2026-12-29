{{-- M72.04 Trucks with bricks that were sold. Needs $sales, $period, $names (item id => class), $maySell. Added by hand (batch 43). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('brick_sales.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('brick_sales.title') }}</h1>@if ($maySell)<a href="{{ route('panel.brick_sales.create') }}" class="btn-primary !py-3">+ {{ __('brick_sales.new') }}</a>@endif</div>
    @include('brick_seasons::partials.nav', ['at' => 'sales'])
    <p class="mb-3 text-sm"><a class="underline" href="{{ route('panel.brick_sales.report') }}">{{ __('brick_sales.report') }}</a></p>
    @include('site_credits::partials.period', ['to' => 'panel.brick_sales.index', 'keep' => []])
    @if ($sales->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('brick_sales.none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($sales as $s)@php $v = $s->voucher; @endphp<li><a href="{{ route('panel.brick_sales.show', $s) }}" @class(['flex justify-between gap-3 px-4 py-3 hover:bg-gray-50', 'text-gray-500' => ! $v->isPosted()])>
            <span class="min-w-0"><span class="font-medium">{{ $v->party?->name ?? __('brick_sales.cash_buyer') }}</span><span class="block text-gray-600">{{ $v->lines->filter(fn ($l) => isset($names[(string) $l->item_id]))->map(fn ($l) => $names[(string) $l->item_id].' '.Display::quantity((float) $l->qty_base))->implode(', ') }}</span><span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([Display::date($v->voucher_date), Display::digits($v->number), $s->truck, $v->isPosted() ? null : __('brick_sales.taken_back')])) }}</span></span>
            <span class="shrink-0 text-right"><span @class(['font-semibold', 'line-through' => ! $v->isPosted()])>{{ Money::show((int) $v->total_paisa) }}</span></span></a></li>@endforeach</ul>
        <div class="mt-3 max-w-3xl">{{ $sales->links() }}</div>
    @endif
</x-layouts.panel>
