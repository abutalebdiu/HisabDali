{{-- M47.05 What has to be renewed for clients (/panel/free_renewals). Needs what RenewalController::index gives. Added by hand (batch 29). --}}
@php use App\Support\Display; $none = $counts['all'] === 0 && $counts['ended'] === 0; $keep = array_filter(['q' => $search, 'kind' => $kind, 'party' => $party?->getKey()]); @endphp
<x-layouts.panel :title="__('free_renewals.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_renewals.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('free_renewals.intro') }}</p></div>
        @allowed('service.freelance.renewal.manage')<a href="{{ route('panel.free_renewals.create', array_filter(['party' => $party?->getKey()])) }}" class="btn-primary w-full justify-center sm:w-auto">+ {{ __('free_renewals.buttons.add') }}</a>@endallowed
    </div>
    @if ($none)<p class="card max-w-3xl text-gray-600">{{ __('free_renewals.none') }}</p>@else
    <nav class="mb-3 flex gap-2 overflow-x-auto pb-1" aria-label="{{ __('free_renewals.title') }}">@foreach (['soon', 'over', 'all', 'ended'] as $v)<a href="{{ route('panel.free_renewals.index', ['view' => $v] + $keep) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $view === $v, 'border-gray-200 text-gray-700 hover:border-gray-300' => $view !== $v]) @if ($view === $v) aria-current="page" @endif>{{ __('free_renewals.views.'.$v) }} ({{ Display::number($counts[$v]) }})</a>@endforeach</nav>
    <form method="GET" action="{{ route('panel.free_renewals.index') }}" class="mb-3 flex max-w-3xl flex-wrap gap-2" role="search"><input type="hidden" name="view" value="{{ $view }}">@if ($party)<input type="hidden" name="party" value="{{ $party->getKey() }}">@endif
        <input type="search" name="q" value="{{ $search }}" class="input sm:max-w-xs" placeholder="{{ __('free_renewals.search') }}" aria-label="{{ __('ui.search') }}">
        <select name="kind" class="input !w-auto" aria-label="{{ __('free_renewals.fields.kind') }}"><option value="">{{ __('free_renewals.every_kind') }}</option>@foreach ($kinds as $key => $words)<option value="{{ $key }}" @selected($kind === $key)>{{ $words }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @if ($party)<p class="mb-3 text-sm">{{ __('free_renewals.fields.party_id') }}: <strong>{{ $party->name }}</strong> <a href="{{ route('panel.free_renewals.index', ['view' => $view]) }}" class="btn-link">{{ __('free_renewals.every_client') }}</a></p>@endif
    @if ($renewals->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('free_renewals.none_view') }}</p>
    @else<div class="card max-w-3xl !p-0">@include('free_renewals::partials.rows', ['rows' => $renewals, 'client' => true])</div><div class="mt-4">{{ $renewals->links() }}</div>@endif
    @endif
    <p class="mt-4 max-w-3xl text-sm text-gray-600">{{ $notice ? __('free_renewals.reminder.on', ['days' => Display::digits($daysText)]) : __('free_renewals.reminder.off') }} {{ __('free_renewals.reminder.client') }}</p>
    @allowed('service.freelance.renewal.manage')
        <details class="card mt-3 max-w-3xl" @if ($errors->has('days')) open @endif><summary class="cursor-pointer font-medium">{{ __('free_renewals.reminder.title') }}</summary>
            <form method="POST" action="{{ route('panel.free_renewals.settings') }}" class="mt-3 space-y-3" novalidate>@csrf
                <label class="flex items-center gap-2"><input type="checkbox" name="renewal_notice" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked($notice)>{{ __('free_renewals.reminder.switch') }}</label>
                <x-form.text name="days" :label="__('free_renewals.fields.days')" :value="Display::digits($daysText)" :help="__('free_renewals.reminder.days_help')" maxlength="60" required />
                <button type="submit" class="btn-secondary">{{ __('free_renewals.buttons.keep') }}</button>
            </form></details>
    @endallowed
</x-layouts.panel>
