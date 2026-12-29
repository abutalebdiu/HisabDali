{{-- M68.04 What is to be bought for an event (/panel/event_costs/events/{event}/buy): words, quantity, a tick when it is there; no sums. Needs $booking, $rows, $older, $n. Added by hand (batch 40). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('event_costs.buy.title')">
    <p class="mb-2 text-sm print:hidden"><a href="{{ route('panel.event_costs.event', $booking) }}" class="btn-link !px-0">← {{ $booking->title }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('event_costs.buy.title') }}</h1><p class="mb-3 text-sm text-gray-600">{{ $booking->title }} · {{ Display::date($booking->event_on) }} · {{ __('event_costs.guests', ['n' => Display::number($booking->guests)]) }}</p>
    @foreach (['form', 'from'] as $f)@error($f)<p class="alert-error max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <form method="POST" action="{{ route('panel.event_costs.buy.store', $booking) }}" class="card max-w-2xl space-y-2" novalidate>@csrf
        @if ($rows->isEmpty())<p class="text-sm text-gray-600">{{ __('event_costs.buy.none') }}</p>@endif
        @foreach ($rows as $r) @php $k = 'list.'.$r->getKey(); @endphp
            <div class="grid grid-cols-[1.75rem_1fr_7rem] items-center gap-2"><input type="checkbox" name="list[{{ $r->getKey() }}][bought]" value="1" class="h-6 w-6 rounded border-gray-300 text-emerald-600" @checked($r->bought_at !== null) aria-label="{{ __('event_costs.buy.bought') }}: {{ $r->words }}">
                <input type="text" name="list[{{ $r->getKey() }}][words]" value="{{ old($k.'.words', $r->words) }}" maxlength="80" class="input" aria-label="{{ __('event_costs.fields.words') }}"><input type="text" name="list[{{ $r->getKey() }}][qty]" value="{{ old($k.'.qty', $r->qty) }}" maxlength="40" class="input" aria-label="{{ __('event_costs.fields.row_qty') }}"></div>
        @endforeach
        @for ($i = 0; $i < $n; $i++)
            <div class="grid grid-cols-[1.75rem_1fr_7rem] gap-2 print:hidden"><span></span><input type="text" name="new[{{ $i }}][words]" value="{{ old("new.$i.words") }}" maxlength="80" class="input" placeholder="{{ __('event_costs.fields.words') }}" aria-label="{{ __('event_costs.fields.words') }}"><input type="text" name="new[{{ $i }}][qty]" value="{{ old("new.$i.qty") }}" maxlength="40" class="input" placeholder="{{ __('event_costs.fields.row_qty') }}" aria-label="{{ __('event_costs.fields.row_qty') }}"></div>
        @endfor
        <p class="help print:hidden">{{ __('event_costs.buy.help') }}</p>
        <div class="flex flex-wrap gap-2 print:hidden"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button>@if ($rows->whereNotNull('bought_at')->isNotEmpty())<a href="{{ route('panel.event_costs.create', ['event' => $booking->getKey(), 'kind' => 'bazar', 'list' => 1]) }}" class="btn-secondary">{{ __('event_costs.buy.write') }}</a>@endif</div>
    </form>
    @if ($older !== [])<form method="POST" action="{{ route('panel.event_costs.buy.copy', $booking) }}" class="card mt-4 flex max-w-2xl flex-wrap items-end gap-2 print:hidden">@csrf<div class="min-w-0 flex-1"><x-form.select name="from" :label="__('event_costs.buy.from')" :options="$older" /></div><button type="submit" class="btn-secondary">{{ __('event_costs.buy.copy') }}</button></form>@endif
</x-layouts.panel>
