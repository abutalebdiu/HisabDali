{{-- M62.03 The board of the work (/panel/tailor_work?step=…): trials that are due, then deliveries by day. No price, no mobile. Needs $groups, $steps, $step. Added by hand (batch 37). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('tailor_work.title')">
    @include('tailor_measures::partials.nav', ['at' => 'work'])
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('tailor_work.title') }}</h1>
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('tailor_work.by_step') }}">
        <a href="{{ route('panel.tailor_work.index') }}" @class(['rounded-lg px-3 py-2', 'bg-gray-800 text-white' => $step === null, 'bg-gray-100 text-gray-700' => $step !== null])>{{ __('tailor_work.all') }}</a>
        @foreach ($steps as $key => $n)<a href="{{ route('panel.tailor_work.index', ['step' => $key]) }}" @if ($step === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-2', 'bg-gray-800 text-white' => $step === $key, 'bg-gray-100 text-gray-700' => $step !== $key])>{{ __('tailor_work.at.'.$key) }} <span class="font-semibold">{{ Display::number($n) }}</span></a>@endforeach
    </nav>
    @if (collect($groups)->sum('count') === 0)<p class="card max-w-3xl text-gray-600">{{ __('tailor_work.none') }}</p>@endif
    <div class="max-w-3xl space-y-5">
        @foreach ($groups as $key => $group)
            @continue($group['count'] === 0)
            <section aria-labelledby="g_{{ $key }}"><h2 id="g_{{ $key }}" @class(['mb-2 font-semibold', 'text-rose-700' => in_array($key, ['late', 'trial_late'], true)])>{{ __('tailor_work.groups.'.$key) }} ({{ Display::number($group['count']) }})</h2>
                <ul class="space-y-3">@foreach ($group['orders'] as $order)<li class="card !p-4">
                    <div class="flex items-start justify-between gap-3"><a href="{{ route('panel.tailor_work.show', $order) }}" class="font-medium underline decoration-gray-300">{{ $order->number() }} · {{ $order->name() }}</a><span class="text-right text-sm text-gray-600">@if ($order->urgent)<span class="font-medium text-rose-700">{{ __('tailor_orders.urgent') }}</span> · @endif {{ __('tailor_orders.due_day', ['day' => Display::date($order->due_on)]) }}@if ($order->trial_on)<span class="block">{{ __('tailor_orders.trial_day', ['day' => Display::date($order->trial_on)]) }}</span>@endif</span></div>
                    <form method="POST" action="{{ route('panel.tailor_work.step', $order) }}">@csrf<ul class="mt-2 divide-y divide-gray-100">@foreach ($order->pieces->when($step !== null, fn ($p) => $p->where('step', $step)) as $piece)@include('tailor_work::partials.piece', ['short' => true])@endforeach</ul></form></li>@endforeach</ul>
                @if ($group['count'] > $group['orders']->count())<p class="help">{{ __('tailor_work.more', ['n' => Display::number($group['count'] - $group['orders']->count())]) }}</p>@endif</section>
        @endforeach
    </div>
</x-layouts.panel>
