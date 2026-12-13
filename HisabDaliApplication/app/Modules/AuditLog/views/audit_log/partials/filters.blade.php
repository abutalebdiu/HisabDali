{{--
    M02.05 The log's filter form, shared by the admin page and the business
    page: dates (at most 366 days), kind, action, search, plus the
    page's own extra drop-down ($extra: name, label, empty label, options, value).
--}}
@php $accent = $accent ?? 'indigo'; @endphp
<form method="GET" action="{{ $action }}" class="card !p-3 mb-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-6 lg:items-end" role="search">
    @foreach ($hidden ?? [] as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <label class="block">
        <span class="label">{{ __('audit_log.from') }}</span>
        <input type="date" name="from" value="{{ $filters->from }}" class="input">
    </label>
    <label class="block">
        <span class="label">{{ __('audit_log.to') }}</span>
        <input type="date" name="to" value="{{ $filters->to }}" class="input">
    </label>
    <label class="block">
        <span class="label">{{ __('audit_log.group') }}</span>
        <select name="group" class="input">
            <option value="">{{ __('audit_log.any_group') }}</option>
            @foreach ($groups as $group)
                <option value="{{ $group }}" @selected($filters->group === $group)>{{ __('audit_log.groups.'.$group) }}</option>
            @endforeach
        </select>
    </label>
    @if (! empty($events))
        <label class="block">
            <span class="label">{{ __('audit_log.event') }}</span>
            <select name="event" class="input">
                <option value="">{{ __('audit_log.any_event') }}</option>
                @foreach ($events as $key => $label)
                    <option value="{{ $key }}" @selected($filters->event === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    @endif
    @isset($extra)
        <label class="block">
            <span class="label">{{ $extra['label'] }}</span>
            <select name="{{ $extra['name'] }}" class="input">
                <option value="">{{ $extra['empty'] }}</option>
                @foreach ($extra['options'] as $key => $label)
                    <option value="{{ $key }}" @selected($extra['value'] === (string) $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    @endisset
    <label class="block">
        <span class="label">{{ __('ui.search') }}</span>
        <input type="search" name="q" value="{{ $filters->search }}" maxlength="100" placeholder="{{ __('audit_log.search_placeholder') }}" class="input">
    </label>
    <div class="flex gap-2 sm:col-span-2 lg:col-span-6">
        <button type="submit" class="btn-primary {{ $accent === 'indigo' ? '!bg-indigo-600 hover:!bg-indigo-700' : '' }}">{{ __('audit_log.filter') }}</button>
        <a href="{{ $action }}{{ ! empty($hidden) ? '?'.http_build_query($hidden) : '' }}" class="btn-link {{ $accent === 'indigo' ? '!text-indigo-700' : '' }}">{{ __('ui.clear') }}</a>
    </div>
</form>

@if ($filters->error)
    <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">{{ __($filters->error) }}</p>
@endif
