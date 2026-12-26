{{-- M63.03 The board of who repairs (/panel/repair_work?step=…): late first, then by day. No customer, no price. Needs $groups, $steps, $step, $waits (by ticket), $held. Added by hand (batch 38). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('repairs.work.title')">
    @include('repairs::partials.nav', ['at' => 'work'])
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('repairs.work.title') }}</h1>
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('repairs.work.by_step') }}">
        <a href="{{ route('panel.repair_work.index') }}" @class(['rounded-lg px-3 py-2', 'bg-gray-800 text-white' => $step === null, 'bg-gray-100 text-gray-700' => $step !== null])>{{ __('repairs.work.all') }}</a>
        @foreach ($steps as $key => $n)<a href="{{ route('panel.repair_work.index', ['step' => $key]) }}" @if ($step === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-2', 'bg-gray-800 text-white' => $step === $key, 'bg-gray-100 text-gray-700' => $step !== $key])>{{ __('repairs.steps.'.$key) }} <span class="font-semibold">{{ Display::number($n) }}</span></a>@endforeach
    </nav>
    @if (collect($groups)->sum('count') === 0)<p class="card max-w-3xl text-gray-600">{{ __('repairs.work.none') }}</p>@endif
    <div class="max-w-3xl space-y-5">
        @foreach ($groups as $key => $group)
            @continue($group['count'] === 0)
            <section aria-labelledby="g_{{ $key }}"><h2 id="g_{{ $key }}" @class(['mb-2 font-semibold', 'text-rose-700' => $key === 'late'])>{{ __('repairs.work.groups.'.$key) }} ({{ Display::number($group['count']) }})</h2>
                <ul class="space-y-3">@foreach ($group['tickets'] as $ticket)<li class="card !p-4">
                    <div class="flex items-start justify-between gap-3"><a href="{{ route('panel.repair_work.show', $ticket) }}" class="font-medium underline decoration-gray-300">{{ $ticket->number() }} · {{ $ticket->thing() }}</a>@include('repairs::partials.state')</div>
                    <p class="text-sm text-gray-700">{{ $ticket->wrong() }}@if ($ticket->due_on) · {{ __('repairs.due_day', ['day' => Display::date($ticket->due_on)]) }}@endif @if ($ticket->worker_name) · {{ $ticket->worker_name }}@endif</p>
                    @if ($ticket->parts->isNotEmpty())<p class="text-sm text-gray-600">{{ $ticket->parts->map(fn ($p) => $p->name.' × '.$p->qtyText())->implode(', ') }}</p>@endif
                    <div class="mt-2">@include('repairs::partials.next', ['wait' => $waits[(string) $ticket->getKey()] ?? false])</div></li>@endforeach</ul>
                @if ($group['count'] > $group['tickets']->count())<p class="help">{{ __('repairs.work.more', ['n' => Display::number($group['count'] - $group['tickets']->count())]) }}</p>@endif</section>
        @endforeach
        @if ($held->isNotEmpty())<section class="card text-sm"><h2 class="font-semibold">{{ __('repairs.work.held') }}</h2><p class="help">{{ __('repairs.work.held_help') }}</p><ul class="mt-2 divide-y divide-gray-100">@foreach ($held as $one)<li class="flex justify-between gap-3 py-2"><span>{{ $one->name }} × {{ Display::quantity($one->qty) }}</span><span class="text-gray-600">{{ __('repairs.work.held_tickets', ['list' => Display::digits($one->tickets)]) }}</span></li>@endforeach</ul></section>@endif
    </div>
</x-layouts.panel>
