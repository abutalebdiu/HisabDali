{{--
    M03.09 Administrative changes on one place (PG-D06 "পরিবর্তন"). Added by hand:
    merge into another active place of the same kind (with or without the places
    below), retire (with an optional replacement), or restore a retired place
    that has no replacement. Each needs a reason or gazette reference.
--}}
@php
    use App\Support\Display;
    $active = $place->isActive();
    $canRestore = $place->status === 'retired' && $place->replaced_by_id === null;
@endphp

<x-layouts.admin :title="__('locations.change.title', ['name' => $place->label()])">
    @include('locations::locations._breadcrumb', ['ancestors' => $ancestors, 'here' => $place])
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1 flex flex-wrap items-center gap-2">
        {{ __('locations.change.title', ['name' => $place->label()]) }}
        @include('locations::locations._status', ['status' => $place->status])
    </h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('locations.change.intro') }}</p>

    @error('reason')
        <p class="alert-error mb-4" role="alert">{{ $message }}</p>
    @enderror

    @if ($active)
        <div class="grid gap-4 lg:grid-cols-2">
            <form method="POST" action="{{ route('admin.locations.merge', [$level, $place->getKey()]) }}" class="card" novalidate>
                @csrf
                @method('PATCH')
                <h2 class="font-semibold">{{ __('locations.change.merge_title') }}</h2>
                <p class="text-sm text-gray-600 mt-1 mb-4">{{ __('locations.change.merge_help') }}</p>
                @if ($targets === [])
                    <p class="rounded-lg bg-gray-50 px-4 py-3 text-sm text-gray-700">{{ __('locations.change.no_targets') }}</p>
                @else
                    <div class="grid gap-4">
                        <x-form.select name="target_id" :label="__('locations.change.target_id')" :options="$targets" :value="is_string($target) && isset($targets[$target]) ? $target : null" required />
                        @if ($activeChildren > 0)
                            <x-form.checkbox name="move_children" :label="__('locations.change.move_children')" :checked="true" :help="__('locations.change.children_note', ['count' => Display::number($activeChildren)]).' '.__('locations.change.move_children_help')" />
                        @endif
                        <x-form.text type="date" name="effective_date" :label="__('locations.change.effective_date')" :value="$today" required />
                        <x-form.text name="reason" :label="__('locations.change.reason')" required maxlength="250" />
                    </div>
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-4">{{ __('locations.change.merge_button') }}</button>
                @endif
            </form>

            <form method="POST" action="{{ route('admin.locations.retire', [$level, $place->getKey()]) }}" class="card" novalidate>
                @csrf
                @method('PATCH')
                <h2 class="font-semibold">{{ __('locations.change.retire_title') }}</h2>
                <p class="text-sm text-gray-600 mt-1 mb-4">{{ __('locations.change.retire_help') }}</p>
                @if ($activeChildren > 0)
                    <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('locations.change.children_note', ['count' => Display::number($activeChildren)]) }}</p>
                @endif
                <div class="grid gap-4">
                    <x-form.select name="successor_id" :label="__('locations.change.successor_id')" :options="$targets" />
                    <x-form.text type="date" name="effective_date" id="retire_effective_date" :label="__('locations.change.effective_date')" :value="$today" required />
                    <x-form.text name="reason" id="retire_reason" :label="__('locations.change.reason')" required maxlength="250" />
                </div>
                <button type="submit" class="btn-secondary mt-4" @disabled($activeChildren > 0)>{{ __('locations.change.retire_button') }}</button>
            </form>
        </div>
    @elseif ($canRestore)
        <form method="POST" action="{{ route('admin.locations.restore', [$level, $place->getKey()]) }}" class="card max-w-xl" novalidate>
            @csrf
            @method('PATCH')
            <h2 class="font-semibold">{{ __('locations.change.restore_title') }}</h2>
            <p class="text-sm text-gray-600 mt-1 mb-4">{{ __('locations.change.restore_help') }}</p>
            <x-form.text name="reason" :label="__('locations.change.reason')" required maxlength="250" />
            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-4">{{ __('locations.change.restore_button') }}</button>
        </form>
    @else
        <p class="card text-gray-600">{{ __('locations.change.not_possible') }}</p>
    @endif

    <a href="{{ route('admin.locations.show', [$level, $place->getKey()]) }}" class="inline-block mt-4 text-sm text-indigo-700 hover:underline">← {{ $place->label() }}</a>
</x-layouts.admin>
