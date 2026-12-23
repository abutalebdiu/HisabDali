{{-- M46.05 Work given outside (/panel/press_outside?tab=…&q=…&party=…). Needs $works, $tab, $tabs, $words, $party, $suppliers, $any, $late, $money. Added by hand (batch 29). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('press_outside.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('press_outside.title') }}</h1>
        @allowed('service.press.outside.create')<a href="{{ route('panel.press_outside.create') }}" class="btn-primary !py-3 text-base">+ {{ __('press_outside.give') }}</a>@endallowed
    </div>
    @include('press_outside::partials.nav', ['at' => 'list'])
    @if (! $any)<p class="card max-w-3xl text-gray-600">{{ __('press_outside.none_yet') }}</p>
    @else
        @if ($late > 0)<p class="mb-3 max-w-3xl rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">{{ __('press_outside.late_line', ['n' => Display::number($late)]) }}</p>@endif
        <form method="GET" action="{{ route('panel.press_outside.index') }}" class="mb-3 flex max-w-2xl flex-wrap gap-2" role="search">
            <input type="search" name="q" value="{{ $words }}" maxlength="60" class="input sm:!w-72" placeholder="{{ __('press_outside.search') }}" aria-label="{{ __('press_outside.search') }}">
            <select name="party" class="input !w-48" aria-label="{{ __('press_outside.fields.party_id') }}"><option value="">{{ __('press_outside.all_suppliers') }}</option>@foreach ($suppliers as $id => $name)<option value="{{ $id }}" @selected($party === (string) $id)>{{ $name }}</option>@endforeach</select>
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        </form>
        <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('press_outside.title') }}">@foreach ($tabs as $one)<a href="{{ route('panel.press_outside.index', ['tab' => $one]) }}" @if ($one === $tab) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $one === $tab, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $one !== $tab])>{{ __('press_outside.tabs.'.$one) }}</a>@endforeach</nav>
        @if ($works->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __($tab === 'out' ? 'press_outside.none_out' : 'press_outside.none') }}</p>
        @else<ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($works as $work)@include('press_outside::partials.row')@endforeach</ul><div class="mt-4">{{ $works->links() }}</div>@endif
    @endif
</x-layouts.panel>
