{{--
    M26.08 Affected subjects (PG-D21 → incident → "ক্ষতিগ্রস্ত"). Added by hand. View key only
    (a Support admin gets 403, AC-M26.08-08). IDs, kinds, categories and notice states only:
    no names or numbers (BR-M26.08-05). Add by a query helper with its window, or by a CSV of
    subject_type,subject_id (at most 100,000 rows; MSG-M26.08-14). Cards on a phone, a table on
    wider screens.
--}}
@php
    use App\Support\Display;
    $at = fn ($t) => $t ? Display::date($t->copy()->timezone('Asia/Dhaka')).' '.Display::digits($t->copy()->timezone('Asia/Dhaka')->format('H:i')) : '—';
    $local = fn ($t) => $t ? $t->copy()->timezone('Asia/Dhaka')->format('Y-m-d\TH:i') : null;
@endphp
<x-layouts.admin :title="$incident->ref.' · '.__('breaches.sections.subjects')">
    <a href="{{ route('admin.breach_incidents.show', $incident) }}" class="btn-link text-sm">← {{ $incident->ref }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('breaches.sections.subjects') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('breaches.subjects_help') }}</p>

    @if ($canUpdate)
        <details class="card mb-4" @if ($errors->any()) open @endif>
            <summary class="cursor-pointer font-medium">{{ __('breaches.subjects_add') }}</summary>
            <form method="POST" action="{{ route('admin.breach_incidents.subjects.store', $incident) }}" enctype="multipart/form-data" class="mt-3 grid gap-4 sm:grid-cols-2">
                @csrf
                <x-form.select name="source" :label="__('breaches.fields.source')" value="query" required :options="__('breaches.options.source')" />
                <x-form.select name="query_key" :label="__('breaches.fields.query_key')" :options="__('breaches.options.query_key')" />
                <x-form.text type="datetime-local" name="window_from" :label="__('breaches.fields.window_from')" :value="$local($incident->started_at ?? $incident->detected_at->copy()->subDay())" />
                <x-form.text type="datetime-local" name="window_to" :label="__('breaches.fields.window_to')" :value="$local($incident->detected_at)" />
                <x-form.text name="path" :label="__('breaches.fields.path')" :help="__('breaches.help.path')" />
                <x-form.text name="ips" :label="__('breaches.fields.ips')" :help="__('breaches.help.ips')" />
                <x-form.text name="user_id" :label="__('breaches.fields.user_id')" />
                <x-form.textarea name="business_ids" :label="__('breaches.fields.business_ids')" :help="__('breaches.help.business_ids')" />
                <div class="sm:col-span-2">
                    <label for="csv_file" class="label">{{ __('breaches.fields.csv_file') }}</label>
                    <input type="file" id="csv_file" name="csv_file" accept=".csv,text/csv" class="input">
                    <p class="mt-1 text-xs text-gray-500">{{ __('breaches.help.csv_file') }}</p>
                    @error('csv_file')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
                <x-form.checkboxes name="data_categories" :label="__('breaches.fields.data_categories')" :value="$incident->data_categories" :options="collect(__('breaches.options.data_categories'))->only($incident->data_categories ?: array_keys(__('breaches.options.data_categories')))->all()" />
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('breaches.subjects_add') }}</button></div>
            </form>
        </details>
    @endif

    <form method="GET" class="flex flex-wrap gap-2 mb-3">
        <select name="type" class="input sm:w-40" onchange="this.form.submit()" aria-label="{{ __('breaches.fields.subject_type') }}">
            <option value="">{{ __('breaches.all_types') }}</option>
            @foreach (__('breaches.options.subject_type') as $key => $label)<option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>@endforeach
        </select>
        <select name="status" class="input sm:w-48" onchange="this.form.submit()" aria-label="{{ __('breaches.fields.notice_status') }}">
            <option value="">{{ __('breaches.all_states') }}</option>
            @foreach (__('breaches.options.notice_status') as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach
        </select>
    </form>

    @if ($subjects->isEmpty())
        <p class="card text-gray-600">{{ __('breaches.subjects_empty') }}</p>
    @else
        <div class="space-y-2 sm:hidden">
            @foreach ($subjects as $s)
                <div class="card !p-4 text-sm">
                    <p class="font-medium">{{ __('breaches.options.subject_type.'.$s->subject_type) }} · <span class="font-mono text-xs">{{ $s->subject_id }}</span></p>
                    <p class="text-xs text-gray-500">{{ __('breaches.options.notice_status.'.$s->notice_status) }}@if ($s->sms_status) · SMS {{ __('breaches.options.sms_status.'.$s->sms_status) }}@endif @if ($s->guardian_sms) · {{ __('breaches.guardian_sms', ['state' => __('breaches.options.sms_status.'.$s->guardian_sms)]) }}@endif @if ($s->legal_hold && ! $s->released_at) · {{ __('breaches.legal_hold') }}@endif</p>
                </div>
            @endforeach
        </div>
        <div class="card overflow-x-auto p-0 hidden sm:block">
            <table class="table">
                <thead><tr>
                    <th>{{ __('breaches.fields.subject_type') }}</th><th>ID</th><th>{{ __('breaches.fields.data_categories') }}</th>
                    <th>{{ __('breaches.fields.notice_status') }}</th><th>{{ __('breaches.legal_hold') }}</th><th>{{ __('breaches.fields.source') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($subjects as $s)
                        <tr>
                            <td class="text-sm">{{ __('breaches.options.subject_type.'.$s->subject_type) }}</td>
                            <td class="font-mono text-xs">{{ $s->subject_id }}</td>
                            <td class="text-xs">{{ collect($s->data_categories)->map(fn ($c) => __('breaches.options.data_categories.'.$c))->implode(', ') }}</td>
                            <td class="text-sm">{{ __('breaches.options.notice_status.'.$s->notice_status) }}@if ($s->notified_at)<span class="block text-xs text-gray-500">{{ $at($s->notified_at) }}</span>@endif @if ($s->sms_status)<span class="block text-xs text-gray-500">SMS {{ __('breaches.options.sms_status.'.$s->sms_status) }}</span>@endif @if ($s->guardian_sms)<span class="block text-xs text-gray-500">{{ __('breaches.guardian_sms', ['state' => __('breaches.options.sms_status.'.$s->guardian_sms)]) }}</span>@endif</td>
                            <td class="text-sm">{{ $s->legal_hold && ! $s->released_at ? __('breaches.options.yes_no.yes') : '—' }}</td>
                            <td class="text-sm">{{ __('breaches.options.source.'.$s->source) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $subjects->links() }}</div>
    @endif
</x-layouts.admin>
