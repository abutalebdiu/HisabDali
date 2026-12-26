{{-- M63.03 Things taken in for repair (/panel/repairs?tab=…&q=…). Needs $tickets, $money (by ticket), $words, $tab, $tabs, $late (ready and not collected). Added by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Repairs\Support\RepairSettings; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('commerce.phone_shop.repair.create'); @endphp
<x-layouts.panel :title="__('repairs.title')">
    @include('repairs::partials.nav', ['at' => 'tickets'])
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('repairs.title') }}</h1>
        @if ($may)<a href="{{ route('panel.repairs.create') }}" class="btn-primary !py-3 text-base">+ {{ __('repairs.new') }}</a>@endif
    </div>
    <form method="GET" action="{{ route('panel.repairs.index') }}" class="mb-3 flex max-w-xl gap-2" role="search">
        <input type="search" name="q" value="{{ $words }}" maxlength="60" class="input" placeholder="{{ __('repairs.search') }}" aria-label="{{ __('repairs.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @if ($words !== '')<p class="mb-3 text-sm">{{ __('repairs.found', ['q' => $words]) }} · <a href="{{ route('panel.repairs.index') }}" class="btn-link !px-0">{{ __('ui.clear') }}</a></p>
    @else<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('repairs.title') }}">@foreach ($tabs as $one)<a href="{{ route('panel.repairs.index', ['tab' => $one]) }}" @if ($one === $tab) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-gray-800 text-white' => $one === $tab, 'bg-gray-100 text-gray-700' => $one !== $tab])>{{ __('repairs.tabs.'.$one) }}</a>@endforeach</nav>@endif
    @if ($late > 0)<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm"><a href="{{ route('panel.repairs.index', ['tab' => 'waiting']) }}" class="text-amber-900 underline">{{ __('repairs.late_link', ['n' => Display::number($late)]) }}</a></p>@endif
    @if ($tickets->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('repairs.none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($tickets as $ticket)
            @php $m = $money[(string) $ticket->getKey()]; $days = $ticket->state === 'ready' ? $ticket->waits() : 0; @endphp
            <li class="px-4 py-3"><a href="{{ route('panel.repairs.show', $ticket) }}" class="flex items-start justify-between gap-3 hover:bg-gray-50">
                <span class="min-w-0"><span class="block font-medium">{{ $ticket->number() }} · {{ $ticket->name() }}</span><span class="block text-sm text-gray-600">{{ $ticket->thing() }} · {{ $ticket->wrong() }}</span>
                    @if ($ticket->isOpen())<span @class(['block text-sm', 'font-medium text-rose-700' => $ticket->isLate() || $days >= (int) RepairSettings::get('waits_long_days'), 'text-gray-600' => ! $ticket->isLate() && $days < (int) RepairSettings::get('waits_long_days')])>{{ $days > 0 ? __('repairs.waits', ['n' => Display::number($days)]) : ($ticket->due_on ? __('repairs.due_day', ['day' => Display::date($ticket->due_on)]) : __('repairs.no_day')) }}</span>@endif</span>
                <span class="shrink-0 text-right text-sm">@include('repairs::partials.state')@if ($m['due'] > 0)<span class="mt-1 block">{{ __('repairs.left', ['sum' => Money::show($m['due'])]) }}</span>@endif</span></a>
                @if ($tab === 'waiting' && $words === '')<div class="mt-2 flex flex-wrap items-center gap-3 text-sm">@if ($ticket->told_on)<span class="text-gray-600">{{ __('repairs.told', ['day' => Display::date($ticket->told_on)]) }}</span>@endif
                    @if ($may)@if (filled($ticket->party?->mobile))<a href="tel:{{ $ticket->party->mobile }}" class="btn-secondary">{{ __('repairs.call') }}</a>@endif<form method="POST" action="{{ route('panel.repairs.told', $ticket) }}">@csrf<button type="submit" class="btn-secondary">{{ __('repairs.tell') }}</button></form>@endif</div>@endif</li>
        @endforeach</ul>
        <div class="mt-4 max-w-3xl">{{ $tickets->links() }}</div>
    @endif
</x-layouts.panel>
