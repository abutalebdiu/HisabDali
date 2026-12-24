{{-- M50.02 Which flat owes how much (/panel/flat_charges/dues), by age. Needs what DuesController::index gives. Added by hand (batch 31). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; $with = array_filter(['q' => $words]); @endphp
<x-layouts.panel :title="__('flat_charges.dues.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('flat_charges.dues.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('flat_charges.dues.help') }}</p>
    @include('flat_charges::partials.nav')
    <form method="GET" action="{{ route('panel.flat_charges.dues') }}" class="mb-3 flex gap-2" role="search"><input type="search" name="q" value="{{ $words }}" placeholder="{{ __('flats.list.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $words !== '' ? __('ui.no_match') : __('flat_charges.dues.none') }}</p>@else
        <p class="mb-2 font-medium">{{ __('flat_charges.dues.total', ['n' => Display::number($rows->count()), 'sum' => SheetList::sum((int) $rows->sum(fn ($r) => $r->state['owed']))]) }}</p>
        @foreach ($ages as $age => $list)
            <h2 class="mb-1 mt-3 text-sm font-semibold text-gray-700">{{ __('flat_charges.dues.ages.'.$age) }}: {{ SheetList::sum((int) $list->sum(fn ($r) => $r->state['owed'])) }}</h2>
            <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($list as $r)
                <li class="px-4 py-3"><div class="flex items-start gap-3"><a href="{{ route('panel.flat_charges.flat', $r->flat) }}" class="min-w-0 flex-1"><strong class="text-base text-emerald-800">{{ $r->flat->label() }}</strong> {{ $r->party?->name }}<span class="block text-gray-600">{{ __('flat_charges.dues.since', ['date' => SheetList::date($r->state['since'])]) }}@if ($r->state['months'] > 0), {{ __('flat_charges.dues.months', ['n' => Display::number($r->state['months'])]) }}@endif</span>@if ($r->fine['paisa'] > 0)<span class="block text-gray-600">{{ __('flat_charges.dues.fine', ['sum' => SheetList::sum($r->fine['paisa'])]) }}</span>@endif</a>
                    <span class="shrink-0 text-right"><strong class="tabular-nums">{{ SheetList::sum($r->state['owed']) }}</strong>@if ($may['record'])<a href="{{ route('panel.flat_charges.take', $r->flat) }}" class="mt-1 block underline">{{ __('flat_charges.buttons.take') }}</a>@endif</span></div>
                    <details class="mt-1"><summary class="cursor-pointer text-xs text-gray-700">{{ __('flat_charges.dues.words') }}</summary><div class="mt-2">@include('coop_savings::partials.copy', ['text' => $texts[$r->id], 'id' => 'text_'.$r->id])</div></details></li>
            @endforeach</ul>
        @endforeach
        <p class="mt-3 flex flex-wrap gap-2"><a href="{{ route('panel.flat_charges.dues.print', $with) }}" class="btn-secondary">{{ __('flat_charges.buttons.print') }}</a>@include('flat_notices::partials.sms_link')@if ($excel)<a href="{{ route('panel.flat_charges.dues.print', $with + ['export' => 'xlsx']) }}" class="btn-secondary">{{ __('flat_charges.buttons.excel') }}</a>@endif</p><p class="help mt-2 max-w-3xl">{{ __('flat_charges.dues.private') }}</p>
    @endif
</x-layouts.panel>
