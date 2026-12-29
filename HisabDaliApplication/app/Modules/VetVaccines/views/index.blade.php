{{-- M78.03 "টিকা": the days that have passed, today and the next ones, by owner; what was given and not sold. Needs $groups (over, today, next => cards), $ahead, $choices, $today, $any, $waiting, $maySell, $sms, $texts, $set, $empty. Added by hand (batch 45). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('vet_vaccines.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('vet_vaccines.title') }}</h1>
        @allowed('health.vet.vaccine.record')<a href="{{ route('panel.vet_vaccines.create') }}" class="btn-primary">+ {{ __('vet_vaccines.new') }}</a>@endallowed
    </div>
    @include('vet_vaccines::partials.nav', ['at' => 'days'])
    @if ($empty)<p class="mb-3 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">{{ __('vet_sms.empty') }}</p>@endif
    @if ($waiting->isNotEmpty())
        <details class="card mb-4 border-amber-300 bg-amber-50 text-sm" @if ($waiting->count() <= 3) open @endif><summary class="cursor-pointer font-medium text-amber-900">{{ __('vet_vaccines.list.waiting', ['n' => Display::number($waiting->count())]) }}</summary>
            <p class="mt-1 text-gray-700">{{ __('vet_vaccines.list.waiting_help') }}</p>
            <ul class="mt-2 divide-y divide-amber-200">@foreach ($waiting as $row)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><a href="{{ route('panel.vet_vaccines.show', $row) }}" class="underline decoration-gray-300">{{ $row->animal->party->name }} · {{ $row->name }} · {{ Display::date($row->given_on) }}</a>@if ($maySell)<a href="{{ route('panel.vet_vaccines.sell', $row) }}" class="btn-secondary !py-1.5">{{ __('vet_vaccines.sell.button') }}</a>@endif</li>@endforeach</ul></details>
    @endif
    @if (! $any)<p class="card max-w-2xl text-gray-600">{{ __('vet_vaccines.list.none_yet') }}</p>
    @else
        @foreach ($groups as $key => $cards)
            @if ($cards->isNotEmpty() || $key === 'today')
                <section class="mb-5"><h2 class="mb-2 text-lg font-semibold">{{ __('vet_vaccines.list.'.$key) }}@if ($cards->isNotEmpty()) ({{ Display::number($cards->sum(fn ($c) => $c->count())) }})@endif</h2>
                    @if ($cards->isEmpty())<p class="card text-sm text-gray-600">{{ __('vet_vaccines.list.none_today') }}</p>@else
                        <ul class="grid gap-3 lg:grid-cols-2">@foreach ($cards as $id => $rows)@include('vet_vaccines::partials.owner', ['rows' => $rows, 'sms' => $key === 'over' ? null : $sms?->get($id), 'text' => $texts])@endforeach</ul>@endif</section>
            @endif
        @endforeach
        <p class="flex flex-wrap gap-2 text-sm print:hidden">{{ __('vet_vaccines.list.ahead') }} @foreach ($choices as $n)<a href="{{ route('panel.vet_vaccines.index', ['days' => $n]) }}" @class(['underline' => $n !== $ahead, 'font-semibold' => $n === $ahead])>{{ __('vet_vaccines.list.days', ['n' => Display::number($n)]) }}</a>@endforeach</p>
    @endif
</x-layouts.panel>
