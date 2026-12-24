{{-- M50.02 Single dues. Needs $levies, $funds. Added by hand (batch 31). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; @endphp
<x-layouts.panel :title="__('flat_charges.levies.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('flat_charges.levies.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('flat_charges.levies.help') }}</p></div>@if ($may['manage'])<a href="{{ route('panel.flat_charges.levies.create') }}" class="btn-primary">+ {{ __('flat_charges.levies.new') }}</a>@endif</div>
    @include('flat_charges::partials.nav')
    @if ($levies->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('flat_charges.levies.none') }}</p>@else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($levies as $l)<li><a href="{{ route('panel.flat_charges.levy', $l->id) }}" class="block px-4 py-3 hover:bg-gray-50"><span class="flex justify-between gap-3"><strong class="text-base text-emerald-800">{{ $l->title }}</strong><span class="tabular-nums">{{ SheetList::sum($l->came) }} / {{ SheetList::sum($l->asked) }}</span></span>
            <span class="block text-gray-600">{{ SheetList::date($l->day) }}@if ($l->fund_id) · {{ $funds[$l->fund_id] ?? '' }}@endif · {{ $l->open > 0 ? __('flat_charges.levies.open', ['n' => Display::number($l->open)]) : __('flat_charges.levies.done') }}</span></a></li>@endforeach</ul>
    @endif
</x-layouts.panel>
