{{--
    M26.10 Column matching (§7.10 column_map). Added by hand: for each column
    of the kind (required ones marked), the file column it is read from,
    already matched by header name in Bangla or English where it could be;
    the first rows of the file are shown so the person can see what each
    column holds. Saving runs the preview.
--}}
@php
    use App\Support\Display;
    $headers = (array) $import->headers;
    $choices = [];
    foreach ($headers as $i => $header) {
        $choices[(string) $i] = ($header !== '' ? $header : __('imports.no_header_name')).' ('.__('imports.column_n', ['n' => Display::number($i + 1)]).')';
    }
    $map = (array) $import->column_map;
@endphp

<x-layouts.panel :title="__('imports.columns_title')">
    <a href="{{ route('panel.imports.index') }}" class="btn-link !px-0 text-sm">← {{ __('imports.title') }}</a>
    <h1 class="text-xl font-semibold mt-1 mb-1">{{ __('imports.columns_title') }}</h1>
    <p class="text-sm text-gray-600 mb-1">{{ __('imports.options.kind.'.$import->kind) }} · <span class="break-all">{{ $import->original_name }}</span> · {{ __('imports.rows_n', ['n' => Display::number($import->row_count)]) }}</p>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('imports.columns_intro') }}</p>

    <form method="POST" action="{{ route('panel.imports.match', $import) }}" class="card max-w-2xl" novalidate>
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($handler->columns() as $column => $required)
                @php $value = old('map.'.$column, $map[$column] ?? null); @endphp
                <x-form.select name="map[{{ $column }}]" :label="$handler->label($column).($required ? ' *' : '')" :value="$value === null ? '' : (string) $value"
                    :options="$choices" :help="__('imports.column_help.'.$import->kind.'.'.$column)" />
            @endforeach
        </div>
        @error('map')<p class="error mt-2">{{ $message }}</p>@enderror

        <div class="flex gap-2 mt-6">
            <button type="submit" class="btn-primary">{{ __('imports.check_rows') }}</button>
            <a href="{{ route('panel.imports.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>

    @if ($sample->isNotEmpty())
        <section class="mt-6">
            <h2 class="text-sm font-semibold text-gray-700 mb-2">{{ __('imports.sample_title') }}</h2>
            <div class="card overflow-x-auto p-0">
                <table class="table text-sm">
                    <thead>
                        <tr>
                            <th>{{ __('imports.row') }}</th>
                            @foreach ($headers as $header)
                                <th>{{ $header !== '' ? $header : '—' }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sample as $row)
                            <tr>
                                <td>{{ Display::number($row->row_no) }}</td>
                                @foreach ($headers as $i => $header)
                                    <td class="whitespace-nowrap">{{ ((array) $row->cells)[$i] ?? '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-layouts.panel>
