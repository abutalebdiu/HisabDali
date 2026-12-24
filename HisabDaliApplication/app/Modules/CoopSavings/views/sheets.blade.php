{{-- M49.02 Times of collecting, newest first (/panel/coop_savings/sheets). Needs $sheets. Added by hand (batch 30). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; @endphp
<x-layouts.panel :title="__('coop_savings.sheets.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('coop_savings.sheets.title') }}</h1>
    @include('coop_savings::partials.nav')
    @if ($sheets->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('coop_savings.sheets.none') }}</p>@else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($sheets as $s)
            <li><a href="{{ route('panel.coop_savings.sheet', $s) }}" class="flex justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium">{{ Display::date($s->day) }}@if ($s->group_words) · {{ $s->group_words }}@endif</span><span class="block text-gray-600">{{ $s->kind === 'old' ? __('coop_savings.sheets.old') : $s->account?->label() }} · {{ __('coop_savings.sheets.people', ['n' => Display::number($s->people)]) }} · {{ $s->creator?->name }}</span></span><span class="shrink-0 font-semibold tabular-nums">{{ $s->people > 0 ? SheetList::sum((int) $s->saved + (int) $s->fines) : __('coop_savings.undone') }}</span></a></li>
        @endforeach</ul>
        <div class="mt-4">{{ $sheets->links() }}</div>@endif
</x-layouts.panel>
