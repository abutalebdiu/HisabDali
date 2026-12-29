{{-- M73.02, M74.02 Money taken, the newest first; of one day also who took how much. Needs what EduReceiptController::index gives. Added by hand (batch 43). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; @endphp
<x-layouts.panel :title="__('edu_fees.receipts.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('edu_fees.receipts.title') }}@if ($day), {{ SheetList::date($day) }}@endif</h1>
    @include('edu_fees::partials.nav')
    <form method="GET" action="{{ $to('fees.receipts') }}" class="mb-3 flex flex-wrap items-end gap-2"><div><label for="f_day" class="label">{{ __('edu_fees.fields.day') }}</label><input type="date" id="f_day" name="day" value="{{ $day ?? $today }}" max="{{ $today }}" class="input"></div><button type="submit" class="btn-secondary">{{ __('edu_fees.buttons.show') }}</button>@if ($day || $party)<a href="{{ $to('fees.receipts') }}" class="btn-link">{{ __('ui.clear') }}</a>@endif</form>
    @if ($takings !== [])<section class="card mb-3 max-w-3xl"><p class="text-xl font-semibold tabular-nums">{{ SheetList::sum(array_sum(array_column($takings, 'paisa'))) }}</p>@include('edu_fees::partials.takings')</section>@endif
    @if ($receipts->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __($day || $party ? 'ui.no_match' : 'edu_fees.receipts.none') }}</p>@else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($receipts as $r)<li><a href="{{ $to('fees.receipt', $r) }}" class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0 flex-1"><strong class="text-emerald-800">{{ $r->lines->map(fn ($l) => $l->charge->student)->unique('id')->map(fn ($s) => $s->plain())->implode('; ') }}</strong>@if ($may['students'])<span class="block">{{ $r->party?->name }}</span>@endif<span class="block text-gray-600">{{ Display::date($r->day) }} · {{ Display::digits($r->number()) }}</span></span>
            <span class="shrink-0 text-right"><span @class(['tabular-nums', 'text-gray-500 line-through' => ! $r->stands()])>{{ SheetList::sum($r->amount_paisa) }}</span>@if (! $r->stands())<span class="block text-xs text-red-700">{{ __('edu_fees.receipts.undone') }}</span>@endif</span></a></li>@endforeach</ul>
        <div class="mt-3">{{ $receipts->links() }}</div>
    @endif
</x-layouts.panel>
