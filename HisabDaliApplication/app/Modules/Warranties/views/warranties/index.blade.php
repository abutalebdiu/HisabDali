{{-- M63.02 "Is there a warranty?": search and list. Needs $rows, $filters, $filtered, $formats. Written by hand (batch 38). --}}
@php use App\Support\Access\Access; use App\Support\Display; $seesSale = Access::allows('core.sales.sale.view'); @endphp
<x-layouts.panel :title="__('warranties.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('warranties.title') }}</h1>
        @allowed('commerce.phone_shop.warranty.manage')<a href="{{ route('panel.warranty_claims.create') }}" class="btn-primary">{{ __('warranty_claims.new') }}</a>@endallowed
    </div>
    @include('phone_goods::partials.nav', ['at' => 'warranties'])
    <form method="GET" action="{{ route('panel.warranties.index') }}" class="card mb-4 flex flex-wrap items-end gap-2" role="search">
        <label class="block grow"><span class="label">{{ __('warranties.ask') }}</span><input type="search" name="q" value="{{ $filters['q'] }}" class="input text-lg" autocomplete="off" autofocus placeholder="{{ __('warranties.ask_hint') }}"></label>
        @if ($filters['tab'] !== '')<input type="hidden" name="tab" value="{{ $filters['tab'] }}">@endif
        <button type="submit" class="btn-primary">{{ __('ui.search') }}</button>
        @if ($filtered)<a href="{{ route('panel.warranties.index') }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    <p class="mb-3 flex flex-wrap gap-2 text-sm">@foreach (['' => 'all', 'runs' => 'runs', 'soon' => 'soon', 'ended' => 'ended', 'void' => 'void'] as $key => $word)<a href="{{ route('panel.warranties.index', array_filter(['q' => $filters['q'], 'tab' => $key])) }}" @if ($filters['tab'] === $key) aria-current="page" @endif @class(['rounded-full px-3 py-1.5', 'bg-emerald-100 text-emerald-800' => $filters['tab'] === $key, 'bg-gray-100 text-gray-700' => $filters['tab'] !== $key])>{{ __('warranties.tabs.'.$word) }}</a>@endforeach</p>
    @if ($rows->isEmpty())
        <p class="card max-w-2xl text-gray-600">{{ $filtered ? __('warranties.not_found') : __('warranties.none') }}</p>
    @else
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.warranties.index', array_filter($filters) + ['export' => $f])])
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($rows as $w)
                @php $standing = $w->standing(); @endphp
                <li class="card text-sm"><a href="{{ route('panel.warranties.show', $w) }}" class="block">
                    <span class="flex flex-wrap items-start justify-between gap-2"><span class="font-semibold">{{ $w->item?->name }}</span><span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-emerald-100 text-emerald-800' => $standing === 'runs', 'bg-gray-100 text-gray-700' => $standing !== 'runs'])>{{ __('warranties.standing.'.$standing) }}</span></span>
                    @if ($w->unit)<span class="block font-mono">{{ $w->unit->label() }}</span>@endif
                    <span class="block text-gray-700">{{ __('warranties.until', ['day' => Display::date($w->ends_on)]) }} · {{ __('warranties.by.'.$w->given_by) }}</span>
                    <span class="block text-gray-600">{{ $w->sale?->number }} · {{ Display::date($w->starts_on) }}@if ($seesSale && $w->sale?->party) · {{ $w->sale->party->name }}@endif</span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
