{{-- M63.02 Things under warranty: ready to hand over first, then what is here and what is at a centre, the longest first. Needs $rows, $tab, $q, $counts, $late. Written by hand (batch 38). --}}
@php use App\Modules\Warranties\Support\Claims; use App\Support\Display; @endphp
<x-layouts.panel :title="__('warranty_claims.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('warranty_claims.title') }}</h1>
        <div class="flex flex-wrap gap-2"><a href="{{ route('panel.warranty_claims.report') }}" class="btn-secondary">{{ __('warranty_claims.report.title') }}</a>@allowed('commerce.phone_shop.warranty.manage')<a href="{{ route('panel.warranty_claims.create') }}" class="btn-primary">{{ __('warranty_claims.new') }}</a>@endallowed</div>
    </div>
    @include('phone_goods::partials.nav', ['at' => 'claims'])
    <form method="GET" action="{{ route('panel.warranty_claims.index') }}" class="mb-3 flex flex-wrap gap-2" role="search"><input type="search" name="q" value="{{ $q }}" class="input sm:max-w-72" placeholder="{{ __('warranty_claims.search') }}" aria-label="{{ __('ui.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>@if ($q !== '')<a href="{{ route('panel.warranty_claims.index') }}" class="btn-link">{{ __('ui.clear') }}</a>@endif</form>
    <p class="mb-3 flex flex-wrap gap-2 text-sm">@foreach (['' => 'open', 'here' => 'here', 'sent' => 'sent', 'late' => 'late', 'back' => 'back', 'done' => 'done'] as $key => $word)<a href="{{ route('panel.warranty_claims.index', array_filter(['state' => $key, 'q' => $q])) }}" @if ($tab === $key) aria-current="page" @endif @class(['rounded-full px-3 py-1.5', 'bg-emerald-100 text-emerald-800' => $tab === $key, 'bg-gray-100 text-gray-700' => $tab !== $key])>{{ __('warranty_claims.tabs.'.$word) }}@if ($key !== '' && ($counts[$key] ?? 0) > 0) ({{ Display::number($counts[$key]) }})@endif</a>@endforeach</p>
    @if ($rows->isEmpty())
        <p class="card max-w-2xl text-gray-600">{{ $q !== '' || $tab !== '' ? __('ui.no_match') : __('warranty_claims.none') }}</p>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($rows as $c)
                @php $days = Claims::daysAway($c); $isLate = $c->state === 'sent' && $days >= $late; @endphp
                <li @class(['card text-sm', 'border-amber-300 bg-amber-50' => $isLate])><a href="{{ route('panel.warranty_claims.show', $c) }}" class="block">
                    <span class="flex flex-wrap items-start justify-between gap-2"><span class="font-semibold">#{{ Display::number($c->no) }} · {{ $c->thing }}</span><span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ __('warranty_claims.states.'.$c->state) }}</span></span>
                    @if ($c->number)<span class="block font-mono">{{ $c->number }}</span>@endif
                    <span class="block text-gray-700">{{ $c->fault }}</span>
                    <span class="block text-gray-600">{{ implode(' · ', array_filter([$c->party?->name, Display::date($c->came_on), $c->state === 'sent' ? $c->center?->label() : null, $c->state === 'sent' ? __('warranty_claims.days_away', ['n' => Display::number($days)]) : null, $c->result ? __('warranty_claims.results.'.$c->result) : null])) }}</span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
