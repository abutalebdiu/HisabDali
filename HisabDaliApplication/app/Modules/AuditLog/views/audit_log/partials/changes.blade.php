{{--
    M02.05 "What changed": one row per field, old → new. Values were masked
    when the event was written (FR-M02.05-04).
    @include('audit_log::audit_log.partials.changes', ['changes' => $log->changes])
--}}
@php
    $show = function ($value) {
        if ($value === null || $value === '') {
            return '—';
        }
        if (is_bool($value)) {
            return $value ? __('ui.yes') : __('ui.no');
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return \App\Support\Display::digits((string) $value);
    };
    $fieldName = fn (string $field) => \Illuminate\Support\Facades\Lang::has('audit_log.field_names.'.$field) ? __('audit_log.field_names.'.$field) : $field;
@endphp

@if (empty($changes))
    <p class="text-sm text-gray-500">{{ __('audit_log.no_changes') }}</p>
@else
    <div class="overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>{{ __('audit_log.field') }}</th>
                    <th>{{ __('audit_log.old') }}</th>
                    <th>{{ __('audit_log.new') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($changes as $field => $pair)
                    @php [$old, $new] = is_array($pair) && array_is_list($pair) && count($pair) === 2 ? $pair : [null, $pair]; @endphp
                    <tr>
                        <td class="font-medium">{{ $fieldName((string) $field) }}</td>
                        <td class="text-gray-500 break-all">{{ $show($old) }}</td>
                        <td class="break-all">{{ $show($new) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
