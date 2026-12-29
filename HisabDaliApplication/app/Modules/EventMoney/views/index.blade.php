{{-- M68.03 Who owes what for an event (/panel/event_money?tab=…). A press opens the booking, where the money is taken. Needs $board, $tab, $tabs, $most. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<x-layouts.panel :title="__('event_money.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('event_money.title') }}</h1>
    @include('event_bookings::partials.nav', ['at' => 'money'])
    <div class="mb-3 flex flex-wrap gap-x-4 gap-y-1">@if (Access::allows('service.events.money.manage'))<a href="{{ route('panel.event_money.rules') }}" class="btn-link !px-0">{{ __('event_money.rules.title') }}</a>@endif<a href="{{ route('panel.event_money.report') }}" class="btn-link !px-0">{{ __('event_money.report.title') }}</a></div>
    <div class="mb-2 flex flex-wrap gap-2 text-sm">@foreach ($tabs as $key)<a href="{{ route('panel.event_money.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-700 text-white' => $tab === $key, 'bg-gray-100 text-gray-700' => $tab !== $key])>{{ __('event_money.tabs.'.$key) }}</a>@endforeach</div>
    <p class="help mb-3">{{ __('event_money.tab_help.'.$tab) }}</p>
    <section class="card max-w-3xl !p-0">
        @if ($board['rows']->isEmpty())<p class="p-4 text-gray-600">{{ __('event_money.none') }}</p>
        @else<p class="border-b border-gray-100 px-4 py-3 font-semibold">{{ __('event_money.sum', ['sum' => Money::show($board['sum'])]) }}</p>
            <ul class="divide-y divide-gray-100">@foreach ($board['rows']->take($most) as $one)
                <li><a href="{{ route('panel.event_bookings.show', $one['booking']) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium">{{ $one['booking']->title }}</span><span class="block text-sm text-gray-700">{{ $one['booking']->customer() }} · {{ Display::date($one['booking']->event_on) }}</span>
                    @if ($one['by'])<span class="block text-xs text-gray-600">{{ __('event_money.by_day', ['day' => Display::date(CarbonImmutable::parse($one['by']))]) }}</span>@endif</span><span class="shrink-0 font-semibold">{{ Money::show($one['sum']) }}</span></a></li>@endforeach</ul>
            @if ($board['rows']->count() > $most)<p class="help px-4 py-2">{{ __('event_money.more', ['n' => Display::number($board['rows']->count() - $most)]) }}</p>@endif
        @endif
    </section>
</x-layouts.panel>
