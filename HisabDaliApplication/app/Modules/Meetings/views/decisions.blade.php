{{-- M49.06 All decisions, open ones first. Needs $decisions, $show, $shows, $words, $today, $may. Added by hand (batch 31). --}}
@php $w = fn (string $k, array $v = []) => __('meetings.'.$k, $v); @endphp
<x-layouts.panel :title="$w('decisions')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('decisions') }}</h1><p class="mb-3 mt-1 text-sm text-gray-600">{{ $w('decisions_intro') }}</p>
    @include('committees::partials.nav', ['at' => 'decisions'])
    <form method="GET" action="{{ route('panel.meetings.decisions.index') }}" class="mb-3 flex max-w-2xl gap-2" role="search"><input type="hidden" name="show" value="{{ $show }}"><input type="search" name="q" value="{{ $words }}" class="input" placeholder="{{ $w('find_decision') }}" aria-label="{{ $w('find_decision') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    <p class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">@foreach ($shows as $one)<a href="{{ route('panel.meetings.decisions.index', array_filter(['show' => $one, 'q' => $words])) }}" @if ($one === $show) aria-current="page" @endif @class(['py-1', 'font-semibold' => $one === $show, 'text-emerald-800 underline' => $one !== $show])>{{ $w('show.'.$one) }}</a>@endforeach</p>
    @if ($decisions->isEmpty())<p class="card text-gray-600">{{ $words === '' && $show === 'all' ? $w('no_decisions_yet') : __('ui.no_match') }}</p>
    @else<ul class="max-w-3xl space-y-3">@foreach ($decisions as $decision)<li class="card">@include('meetings::partials.decision', ['inside' => false])</li>@endforeach</ul><div class="mt-3">{{ $decisions->links() }}</div>@endif
</x-layouts.panel>
