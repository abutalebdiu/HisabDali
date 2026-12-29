{{-- M68.05 Lists of things lent (/panel/gear_hires?tab=…&q=…). First made by hisab:crud, then changed by hand (batch 41). Needs $hires, $money, $words, $tab, $tabs, $late. --}}
@php use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('gear_hires.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('gear_hires.title') }}</h1>@if (Access::allows('service.events.hire.record'))<a href="{{ route('panel.gear_hires.create') }}" class="btn-primary">{{ __('gear_hires.new') }}</a>@endif</div>
    @include('gear_hires::partials.nav', ['at' => 'hires'])
    <form method="GET" action="{{ route('panel.gear_hires.index') }}" class="mb-3 flex max-w-xl gap-2" role="search"><input type="search" name="q" value="{{ $words }}" maxlength="60" class="input" placeholder="{{ __('gear_hires.list.search') }}" aria-label="{{ __('gear_hires.list.search') }}"><button type="submit" class="btn-secondary shrink-0">{{ __('ui.search') }}</button></form>
    @if ($words === '')<div class="mb-2 flex flex-wrap gap-2 text-sm">@foreach ($tabs as $key)<a href="{{ route('panel.gear_hires.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-700 text-white' => $tab === $key, 'bg-gray-100 text-gray-700' => $tab !== $key])>{{ __('gear_hires.list.tabs.'.$key) }}@if ($key === 'late' && $late > 0) ({{ Display::number($late) }})@endif</a>@endforeach</div>
        <p class="help mb-3">{{ __('gear_hires.list.help.'.$tab) }}</p>@endif
    <section class="card max-w-3xl !p-0">
        @if ($hires->isEmpty())<p class="p-4 text-gray-600">{{ __('gear_hires.list.none') }}</p>
        @else<ul class="divide-y divide-gray-100">@foreach ($hires as $hire) @include('gear_hires::partials.row', ['m' => $money[$hire->id]]) @endforeach</ul>@endif
    </section>
    <div class="mt-3 max-w-3xl">{{ $hires->links() }}</div>
</x-layouts.panel>
