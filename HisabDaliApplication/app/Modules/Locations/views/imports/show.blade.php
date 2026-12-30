{{-- M03.05 One file: where it stands, the comparison, apply or cancel (batch 50, by hand). While the server works the page looks again by itself. --}}
@php
    use App\Modules\Locations\Support\Import\PlaceImports;
    use App\Support\Display;
    $id = $import->getKey();
    $change = $import->counted('new') + $import->counted('renamed') + $import->counted('moved') + $import->counted('filled');
    $words = ['new' => Display::number($import->counted('new')), 'renamed' => Display::number($import->counted('renamed')), 'moved' => Display::number($import->counted('moved')), 'missing' => Display::number($import->counted('missing'))];
@endphp
<x-layouts.admin :title="$import->levelLabel()">
    <a href="{{ route('admin.location_imports.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('location_imports.back') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1 flex flex-wrap items-center gap-2">{{ $import->levelLabel() }} @include('locations::imports._status', ['status' => $import->status])</h1>
    <p class="text-sm text-gray-600 mb-4 break-words">{{ $import->file_name }}</p>

    @if ($import->working())
        <div class="card mb-4" role="status">
            <p>{{ $import->status === 'validating' ? __('location_imports.show.validating', ['done' => Display::number($import->rows_done), 'total' => Display::number($import->rows_total)]) : __('location_imports.show.'.($import->status === 'applying' ? 'applying' : 'waiting')) }}</p>
            <a href="{{ route('admin.location_imports.show', $id) }}" class="btn-secondary mt-3">{{ __('location_imports.show.refresh') }}</a>
        </div>
        <script>setTimeout(() => location.reload(), 5000);</script>
    @endif

    @if ($import->status === 'ready')
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $import->reason ?: __('location_imports.msg.ready', $words) }}</p>
    @elseif ($import->status === 'invalid')
        <p class="alert-error mb-4" role="alert">{{ $import->reason ?: __('location_imports.msg.invalid', ['count' => Display::number($import->counted('error'))]) }}</p>
    @elseif ($import->status === 'failed')
        <p class="alert-error mb-4" role="alert">{{ __('location_imports.msg.failed', ['reason' => $import->reason]) }}</p>
    @elseif ($import->status === 'applied')
        <p class="alert-success mb-4">{{ __('location_imports.msg.applied') }}</p>
    @elseif ($import->status === 'cancelled')
        <p class="card mb-4 text-gray-600">{{ __('location_imports.msg.cancelled') }}</p>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <dl class="card h-fit grid gap-x-4 gap-y-2 grid-cols-[7rem_1fr] text-sm">
            <dt class="text-gray-500">{{ __('location_imports.fields.scope') }}</dt><dd class="font-medium">{{ $import->scope_level === null ? __('location_imports.country') : ($scope?->displayLabel() ?? __('locations.not_set')) }}</dd>
            <dt class="text-gray-500">{{ __('location_imports.fields.source') }}</dt><dd>{{ __('location_imports.sources.'.$import->source) }}</dd>
            <dt class="text-gray-500">{{ __('location_imports.fields.source_note') }}</dt><dd class="break-words">{{ $import->source_note }}</dd>
            <dt class="text-gray-500">{{ __('location_imports.fields.rows') }}</dt><dd>{{ Display::number($import->rows_total) }}</dd>
            <dt class="text-gray-500">{{ __('location_imports.fields.when') }}</dt><dd>{{ Display::date($import->created_at->timezone('Asia/Dhaka')) }}</dd>
            @if ($import->uploader)<dt class="text-gray-500">{{ __('location_imports.fields.who') }}</dt><dd>{{ $import->uploader->name }}</dd>@endif
            @if ($import->applier)<dt class="text-gray-500">{{ __('location_imports.fields.applied_by') }}</dt><dd>{{ $import->applier->name }}</dd>@endif
        </dl>

        <div class="lg:col-span-2 space-y-4">
            @if ($import->counts)
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach (['new', 'renamed', 'moved', 'filled', 'unchanged', 'error', 'swapped', 'twin', 'missing', 'same_name'] as $what)
                        @continue($import->counted($what) === 0 && in_array($what, ['filled', 'error', 'same_name', 'swapped', 'twin'], true))
                        <div class="card !p-3">
                            <p class="flex items-baseline justify-between gap-2"><span class="text-sm font-medium text-gray-900">{{ __('location_imports.counts.'.$what) }}</span><span class="text-lg font-semibold">{{ Display::number($import->counted($what)) }}</span></p>
                            <p class="text-xs text-gray-500">{{ __('location_imports.count_help.'.$what) }}</p>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($import->counted('businesses') + $import->counted('people') > 0)
                <p class="rounded-lg bg-sky-50 px-4 py-3 text-sm text-sky-900">{{ __('location_imports.show.old_names', ['businesses' => Display::number($import->counted('businesses')), 'people' => Display::number($import->counted('people'))]) }}</p>
            @endif

            @include('locations::partials.twins')

            @if ($import->canApply() || $import->canCancel())
                <div class="card">
                    @if ($import->canApply() && $change > 0)
                        <p class="text-sm text-gray-600 mb-3">{{ __('location_imports.show.apply_note') }}</p>
                    @elseif ($import->canApply())
                        <p class="text-sm text-gray-600 mb-3">{{ __('location_imports.show.nothing') }}</p>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        @if ($import->canApply() && $change > 0)
                            <form method="POST" action="{{ route('admin.location_imports.apply', $id) }}">@csrf
                                @if ($import->counted('swapped') > 0)
                                    <div class="mb-3 rounded-lg bg-amber-50 px-4 py-3 text-amber-900">
                                        <p class="mb-2 text-sm">{{ __('location_imports.show.swaps', ['count' => Display::number($import->counted('swapped')), 'records' => Display::number($import->counted('swap_records'))]) }}</p>
                                        <x-form.checkbox name="swaps" :label="__('location_imports.show.swaps_tick')" :checked="false" />
                                    </div>
                                @endif
                                <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('location_imports.show.'.($import->status === 'failed' ? 'retry' : 'apply')) }}</button></form>
                        @endif
                        @if ($import->canCancel())
                            <form method="POST" action="{{ route('admin.location_imports.cancel', $id) }}">@csrf<button type="submit" class="btn-secondary">{{ __('location_imports.show.cancel') }}</button></form>
                        @endif
                    </div>
                </div>
            @endif

            @if ($import->samples)
                <div class="card">
                    <h2 class="font-semibold mb-2">{{ __('location_imports.show.samples') }}</h2>
                    <div class="space-y-4">
                        @foreach (['error', 'swapped', 'twin', 'moved', 'renamed', 'new', 'filled', 'missing', 'same_name', 'unchanged'] as $what)
                            @continue(empty($import->samples[$what]))
                            <div>
                                <h3 class="text-sm font-medium text-gray-700">{{ __('location_imports.counts.'.$what) }}</h3>
                                <ul class="mt-1 divide-y divide-gray-100 text-sm">
                                    @foreach ($import->samples[$what] as $row)
                                        <li class="py-1.5 break-words"><span class="font-medium">{{ $row['key'] }}</span>@if ($row['row']) <span class="text-xs text-gray-500">({{ __('location_imports.show.row') }} {{ Display::number($row['row']) }})</span>@endif <span class="block text-gray-600">{{ $row['text'] }}</span></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap gap-2">
                @if ($import->errors_path)<a href="{{ route('admin.location_imports.file', [$id, 'errors']) }}" class="btn-secondary">{{ __('location_imports.show.errors') }}</a>@endif
                @if ($import->diff_path)<a href="{{ route('admin.location_imports.file', [$id, 'diff']) }}" class="btn-secondary">{{ __('location_imports.show.diff') }}</a>@endif
                @if ($import->file_path)<a href="{{ route('admin.location_imports.file', [$id, 'file']) }}" class="btn-secondary">{{ __('location_imports.show.file') }}</a>@endif
            </div>
            @if ($import->files_deleted_at)<p class="text-xs text-gray-500">{{ __('location_imports.show.files_gone', ['days' => Display::number(PlaceImports::rule('file_days'))]) }}</p>@endif
        </div>
    </div>
</x-layouts.admin>
