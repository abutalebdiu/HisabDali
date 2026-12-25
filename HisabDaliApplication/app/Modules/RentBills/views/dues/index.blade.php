{{-- M55.03 Who owes how much (/panel/rent_dues), by house. Needs what RentDueController::index gives. Added by hand (batch 34). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; $with = array_filter(['house' => $house, 'show' => $late ? 'late' : null]); @endphp
<x-layouts.panel :title="__('rent_dues.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('rent_dues.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('rent_dues.help') }}</p>
    @include('rent_bills::partials.nav', ['at' => 'dues'])
    @include('rent_bills::partials.houses', ['route' => 'panel.rent_dues.index', 'with' => array_filter(['show' => $late ? 'late' : null])])
    <p class="mb-3 flex gap-2 text-sm">@foreach (['all' => false, 'late' => true] as $k => $on)<a href="{{ route('panel.rent_dues.index', array_filter(['house' => $house, 'show' => $on ? 'late' : null])) }}" @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $late === $on, 'border-gray-200' => $late !== $on])>{{ __('rent_dues.show.'.$k) }}</a>@endforeach</p>
    @if ($loose > 0)<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('rent_dues.loose_some', ['n' => Display::number($loose)]) }}</p>@endif
    @if ($count === 0)<p class="card max-w-3xl text-gray-600">{{ __('rent_dues.'.($late ? 'none_late' : 'none')) }}</p>@else
        <p class="mb-2 text-lg font-semibold">{{ __('rent_dues.total', ['n' => Display::number($count), 'sum' => SheetList::sum($sum)]) }}</p>
        @foreach ($groups as $name => $rows)
            <h2 class="mb-1 mt-3 text-sm font-semibold text-gray-700">{{ $name }}: {{ SheetList::sum((int) $rows->sum('due')) }}</h2>
            <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $r)@php $t = $r->tenancy; $id = (string) $t->getKey(); @endphp
                <li class="px-4 py-3"><div class="flex items-start gap-3"><a href="{{ route('panel.rent_dues.show', $t) }}" class="min-w-0 flex-1"><strong class="text-base text-emerald-800">{{ $t->unit->label() }}</strong> {{ $t->party?->name }}@if (! $t->isNow()) <span class="text-gray-600">({{ __('rent_dues.left') }})</span>@endif
                        <span @class(['block', 'text-amber-800' => $r->late, 'text-gray-600' => ! $r->late])>{{ $r->since === null ? __('rent_dues.before') : __('rent_dues.'.($r->late ? 'since' : 'until'), ['date' => SheetList::date($r->since)]) }}@if ($r->days > 0), {{ __('rent_dues.days', ['n' => Display::number($r->days)]) }}@endif @if ($r->months > 1) · {{ __('rent_dues.months', ['n' => Display::number($r->months)]) }}@endif</span></a>
                    <span class="shrink-0 text-right"><strong class="tabular-nums">{{ SheetList::sum($r->due) }}</strong>@if ($may['bill_record'])<a href="{{ route('panel.rent_bills.take', ['tenancy' => $id]) }}" class="mt-1 block underline">{{ __('rent_dues.take') }}</a>@endif</span></div>
                    <details class="mt-1"><summary class="cursor-pointer text-xs text-gray-700">{{ __('rent_dues.words') }}</summary><div class="mt-2">@include('coop_savings::partials.copy', ['text' => $texts[$id], 'id' => 'text_'.$id])@if ($sms && $may['bill_record'])<a href="{{ route('panel.rent_dues.remind', $t) }}" class="btn-secondary mt-2">{{ __('rent_dues.sms') }}</a>@endif</div></details></li>
            @endforeach</ul>
        @endforeach
        <p class="mt-3 flex flex-wrap gap-2"><a href="{{ route('panel.rent_dues.print', $with) }}" class="btn-secondary">{{ __('rent_dues.print') }}</a>@if ($may['excel'])<a href="{{ route('panel.rent_dues.print', $with + ['export' => 'xlsx']) }}" class="btn-secondary">{{ __('rent_dues.excel') }}</a>@endif</p>
    @endif
</x-layouts.panel>
