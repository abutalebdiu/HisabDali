{{--
    M22.03 Push choices (web twin of PG-A65, tab "সেটিংস"), added by hand: a business picker at the top
    ("সব ব্যবসা" or one; a business choice overrides the all-business one, FR-M22.03-07), one "ফোনে জানাও"
    switch per group, security shown on and locked with MSG-M22.03-08. In-app items are never switched off.
--}}
<x-layouts.panel :title="__('notifications.prefs.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold">{{ __('notifications.prefs.title') }}</h1>
            <p class="text-sm text-gray-600">{{ __('notifications.prefs.intro') }}</p>
        </div>
        <a href="{{ route('panel.notifications.index') }}" class="btn-secondary">{{ __('notifications.prefs.back') }}</a>
    </div>

    @if (count($businesses) > 1)
        <form method="GET" action="{{ route('panel.notifications.preferences') }}" class="card mb-4 flex flex-wrap items-end gap-2">
            <div class="w-full sm:w-72">
                <label for="business" class="label">{{ __('notifications.prefs.scope') }}</label>
                <select id="business" name="business" class="input" onchange="this.form.submit()">
                    <option value="">{{ __('notifications.prefs.all_businesses') }}</option>
                    @foreach ($businesses as $id => $name)
                        <option value="{{ $id }}" @selected($scope === $id)>{{ $name }}</option>
                    @endforeach
                </select>
                <p class="help">{{ __('notifications.prefs.scope_help') }}</p>
            </div>
            <noscript><button type="submit" class="btn-secondary">{{ __('notifications.inbox.filter') }}</button></noscript>
        </form>
    @endif

    <form method="POST" action="{{ route('panel.notifications.preferences_update') }}" class="card space-y-1">
        @csrf
        @method('PUT')
        <input type="hidden" name="business_id" value="{{ $scope }}">

        @foreach ($groups as $group)
            @php $label = __('notifications.prefs.push_label', ['group' => __('notifications.options.group_key.'.$group)]); @endphp
            @if (in_array($group, $locked, true))
                <div class="flex items-start gap-2 pt-4">
                    <input type="checkbox" id="group_{{ $group }}" checked disabled class="mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600">
                    <div>
                        <label for="group_{{ $group }}" class="text-sm font-medium text-gray-700">{{ $label }}</label>
                        <p class="help">{{ __('notifications.msg.security_locked') }} {{ __('notifications.prefs.group_help.'.$group) }}</p>
                    </div>
                </div>
            @else
                <x-form.checkbox :name="'groups['.$group.']'" :label="$label" :checked="$switches[$group] ?? true"
                                 :help="__('notifications.prefs.group_help.'.$group)" />
            @endif
        @endforeach

        <div class="pt-4">
            <button type="submit" class="btn-primary">{{ __('notifications.prefs.save') }}</button>
        </div>
    </form>
    @include('area_messages::partials.person', ['class' => 'card mt-4'])
</x-layouts.panel>
