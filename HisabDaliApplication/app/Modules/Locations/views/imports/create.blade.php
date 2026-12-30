{{-- M03.05 Bring a CSV file of places: the form, the columns, a sample per level (batch 50, by hand). --}}
@php
    use App\Modules\Locations\Support\Import\ImportLevels;
    use App\Modules\Locations\Support\Import\PlaceImports;
    use App\Support\Display;
    $picked = is_string(old('scope')) ? old('scope') : ($place ? $place->level().':'.$place->getKey() : '');
@endphp
<x-layouts.admin :title="__('location_imports.new')">
    <a href="{{ route('admin.location_imports.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('location_imports.back') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('location_imports.new') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('location_imports.intro') }}</p>

    <div class="grid gap-4 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.location_imports.store') }}" enctype="multipart/form-data" class="card lg:col-span-2 h-fit" novalidate>
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="level_type" :label="__('location_imports.fields.level_type')" :value="$level" :options="ImportLevels::options()" :help="__('location_imports.help.level_type')" required />
                <x-form.select name="source" :label="__('location_imports.fields.source')" :options="__('location_imports.sources')" required />
                <div class="sm:col-span-2">
                    <label for="scope" class="label">{{ __('location_imports.fields.scope') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></label>
                    <select id="scope" name="scope" class="input @error('scope') input-error @enderror" @error('scope') aria-invalid="true" aria-describedby="scope_error" @enderror>
                        <option value="">{{ __('ui.select_one') }}</option>
                        @if ($place)<option value="{{ $place->level() }}:{{ $place->getKey() }}" @selected($picked === $place->level().':'.$place->getKey())>{{ $place->displayLabel() }}</option>@endif
                        <option value="country" @selected($picked === 'country')>{{ __('location_imports.country') }}</option>
                        @foreach ($divisions as $division)
                            <optgroup label="{{ $division->label() }}">
                                <option value="division:{{ $division->getKey() }}" @selected($picked === 'division:'.$division->getKey())>{{ $division->label() }} ({{ __('locations.levels.division') }})</option>
                                @foreach ($division->districts as $district)
                                    <option value="district:{{ $district->getKey() }}" @selected($picked === 'district:'.$district->getKey())>{{ $district->label() }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <p class="help">{{ __('location_imports.help.scope') }}</p>
                    @error('scope')<p id="scope_error" class="error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <x-form.text name="source_note" :label="__('location_imports.fields.source_note')" :help="__('location_imports.help.source_note')" :maxlength="PlaceImports::rule('note_max')" required />
                </div>
                <div class="sm:col-span-2">
                    <label for="file" class="label">{{ __('location_imports.fields.file') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></label>
                    <input id="file" type="file" name="file" accept=".csv,text/csv" class="input @error('file') input-error @enderror" @error('file') aria-invalid="true" aria-describedby="file_error" @enderror required>
                    <p class="help">{{ __('location_imports.help.file', ['mb' => Display::number(PlaceImports::rule('max_kb') / 1024), 'rows' => Display::number(PlaceImports::rule('max_rows')), 'server' => Display::number($serverMb)]) }}</p>
                    @error('file')<p id="file_error" class="error">{{ $message }}</p>@enderror
                </div>
            </div>
            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-6">{{ __('location_imports.show.upload') }}</button>
            <p class="text-xs text-gray-500 mt-4">{{ __('location_imports.help.bigger') }}</p>
            <pre class="mt-1 overflow-x-auto rounded bg-gray-50 p-2 text-xs">php artisan hisab:locations-import list.csv --level=village --source=bbs --note="BBS 2022"</pre>
        </form>

        <div class="space-y-4">
            <section class="card">
                <h2 class="font-semibold">{{ __('location_imports.villages.title') }}</h2>
                <p class="text-sm text-gray-700 mt-1">{{ __('location_imports.villages.body') }}</p>
            </section>
            <section class="card">
                <h2 class="font-semibold">{{ __('location_imports.columns.samples') }}</h2>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach (ImportLevels::options() as $key => $label)
                        <li><a href="{{ route('admin.location_imports.sample', $key) }}" class="text-indigo-700 hover:underline">{{ $label }}</a></li>
                    @endforeach
                </ul>
            </section>
            <section class="card">
                <h2 class="font-semibold">{{ __('location_imports.columns.title') }}</h2>
                <p class="text-sm text-gray-600 mt-1">{{ __('location_imports.columns.intro') }}</p>
                <dl class="mt-3 space-y-2 text-sm">
                    @foreach (ImportLevels::COLUMNS as $column)
                        <div><dt class="font-mono text-xs text-gray-900">{{ $column }}</dt><dd class="text-gray-600">{{ __('location_imports.columns.'.$column, ['types' => collect(ImportLevels::ALL)->pluck(1)->flatten()->implode(', ')]) }}</dd></div>
                    @endforeach
                </dl>
            </section>
        </div>
    </div>
</x-layouts.admin>
