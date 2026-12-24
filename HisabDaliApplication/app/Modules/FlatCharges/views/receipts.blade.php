{{-- M50.02 Money taken, the newest first. Needs $receipts, $day. Added by hand (batch 31). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; @endphp
<x-layouts.panel :title="__('flat_charges.receipts.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('flat_charges.receipts.title') }}@if ($day), {{ SheetList::date($day) }}@endif</h1>
    @include('flat_charges::partials.nav')
    <form method="GET" action="{{ route('panel.flat_charges.receipts') }}" class="mb-3 flex flex-wrap items-end gap-2"><div><label for="f_day" class="label">{{ __('flat_charges.fields.day') }}</label><input type="date" id="f_day" name="day" value="{{ $day }}" max="{{ now('Asia/Dhaka')->toDateString() }}" class="input"></div><button type="submit" class="btn-secondary">{{ __('flat_charges.buttons.show') }}</button>@if ($day)<a href="{{ route('panel.flat_charges.receipts') }}" class="btn-link">{{ __('ui.clear') }}</a>@endif</form>
    @if ($receipts->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __($day ? 'ui.no_match' : 'flat_charges.receipts.none') }}</p>@else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($receipts as $r)<li><a href="{{ route('panel.flat_charges.receipt', $r) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50"><strong class="w-20 shrink-0 text-base text-emerald-800">{{ $r->flat?->label() }}</strong><span class="min-w-0 flex-1">{{ $r->party?->name }}<span class="block text-gray-600">{{ Display::date($r->day) }} · {{ Display::digits($r->number()) }}</span></span>
            <span class="shrink-0 text-right"><span @class(['tabular-nums', 'text-gray-500 line-through' => ! $r->stands()])>{{ SheetList::sum($r->paisa()) }}</span>@if (! $r->stands())<span class="block text-xs text-red-700">{{ __('flat_charges.receipts.undone') }}</span>@endif</span></a></li>@endforeach</ul>
        <div class="mt-3">{{ $receipts->links() }}</div>
    @endif
</x-layouts.panel>
