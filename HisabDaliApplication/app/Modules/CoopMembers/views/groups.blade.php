{{-- M49.01 The own list of groups and days of collection. Needs $groups, $counts. Added by hand (batch 30). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('coop_members.'.$k, $v); $days = (array) $w('days'); @endphp
<x-layouts.panel :title="$w('groups.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('groups.title') }}</h1>
    @include('coop_members::partials.nav', ['at' => 'groups'])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ $w('help.groups') }}</p>
    <form method="POST" action="{{ route('panel.coop_members.groups.store') }}" class="card mb-4 grid max-w-3xl items-end gap-3 sm:grid-cols-3" novalidate>@csrf
        <x-form.text name="name" :label="$w('fields.group_name')" maxlength="60" required /><x-form.select name="collect_day" :label="$w('fields.collect_day')" :options="$days" /><button type="submit" class="btn-primary">{{ $w('groups.add') }}</button></form>
    @if ($groups->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $w('groups.none') }}</p>
    @else<ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($groups as $group)
        <li class="px-4 py-3"><p class="flex justify-between gap-3"><span><span class="font-medium">{{ $group->name }}</span> · {{ $group->dayName() ?? $w('groups.any_day') }}</span><a href="{{ route('panel.coop_members.index', ['group' => $group->getKey()]) }}" class="shrink-0 underline">{{ $w('groups.members', ['n' => Display::number($counts[$group->getKey()] ?? 0)]) }}</a></p>
            <details class="mt-1"><summary class="cursor-pointer text-emerald-800">{{ __('ui.edit') }}</summary>
                <form method="POST" action="{{ route('panel.coop_members.groups.update', $group) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf @method('PUT')
                    <input name="name" value="{{ $group->name }}" class="input min-w-0 flex-1" maxlength="60" aria-label="{{ $w('fields.group_name') }}" required>
                    <select name="collect_day" class="input w-auto" aria-label="{{ $w('fields.collect_day') }}"><option value="">{{ $w('groups.any_day') }}</option>@foreach ($days as $n => $day)<option value="{{ $n }}" @selected($group->collect_day === $n)>{{ $day }}</option>@endforeach</select>
                    <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form>
                <form method="POST" action="{{ route('panel.coop_members.groups.archive', $group) }}" class="mt-2">@csrf<button type="submit" class="text-red-700 underline">{{ $w('groups.archive') }}</button> <span class="text-gray-600">{{ $w('groups.archive_help') }}</span></form></details></li>
    @endforeach</ul>@endif
</x-layouts.panel>
