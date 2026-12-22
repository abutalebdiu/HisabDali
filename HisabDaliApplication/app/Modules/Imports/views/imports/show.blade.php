{{--
    M26.10 One import. Added by hand (the generated show page replaced):
     - previewed: counts (ok, will create, error), MSG-M26.10-02 and the
       first error rows (MSG-M26.10-01), every row with its result and note,
       a filter by result, and "সব আনুন" with the preview token when there
       are 0 errors and the token is fresh; else "আবার দেখুন";
     - done: what was made (items, parties, opening vouchers, stock papers)
       and the undo form while the window lasts and nothing blocks it
       (MSG-M26.10-03), for holders of core.security.import.reverse;
     - undone: when and why.
--}}
@php
    use App\Modules\Imports\Models\Import;
    use App\Modules\Imports\Support\ImportSettings;
    use App\Support\Display;
    $tone = ['ok' => 'bg-emerald-100 text-emerald-800', 'create' => 'bg-sky-100 text-sky-800', 'error' => 'bg-red-100 text-red-800'];
    $created = (array) $import->created_records;
    [$reasonMin, $reasonMax] = ImportSettings::range('undo_reason');
@endphp

<x-layouts.panel :title="__('imports.options.kind.'.$import->kind)">
    <a href="{{ route('panel.imports.index') }}" class="btn-link !px-0 text-sm">← {{ __('imports.title') }}</a>
    <h1 class="text-xl font-semibold mt-1 mb-1">{{ __('imports.options.kind.'.$import->kind) }}</h1>
    <p class="text-sm text-gray-600 mb-4">
        <span class="break-all">{{ $import->original_name }}</span>
        @if ($handler->usesDate()) · {{ __('imports.fields.opening_date') }}: {{ Display::date($import->opening_date) }} @endif
        @if ($import->store) · {{ __('imports.fields.store_id') }}: {{ $import->store->label() }} @endif
        · {{ __('imports.options.status.'.$import->status) }}
    </p>

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-4">
        <div class="card !p-3"><p class="text-xs text-gray-500">{{ __('imports.count.rows') }}</p><p class="text-lg font-semibold">{{ Display::number($import->row_count) }}</p></div>
        <div class="card !p-3"><p class="text-xs text-gray-500">{{ __('imports.count.ok') }}</p><p class="text-lg font-semibold text-emerald-700">{{ Display::number($import->ok_count) }}</p></div>
        <div class="card !p-3"><p class="text-xs text-gray-500">{{ __('imports.count.create') }}</p><p class="text-lg font-semibold text-sky-700">{{ Display::number($import->create_count) }}</p></div>
        <div class="card !p-3"><p class="text-xs text-gray-500">{{ __('imports.count.error') }}</p><p class="text-lg font-semibold {{ $import->error_count > 0 ? 'text-red-700' : '' }}">{{ Display::number($import->error_count) }}</p></div>
    </div>

    @if ($import->status === Import::PREVIEWED)
        @if ($import->error_count > 0)
            <div class="alert-error mb-4" role="alert">
                <p class="font-medium">{{ __('imports.has_errors', ['count' => Display::number($import->error_count)]) }}</p>
                <ul class="mt-2 text-sm list-disc pl-5">
                    @foreach ($errorRows as $row)
                        @foreach ((array) $row->errors as $error)
                            <li>{{ __('imports.row_error', ['row' => Display::number($row->row_no), 'field' => $error['label'] ?? $error['field'], 'message' => $error['message']]) }}</li>
                        @endforeach
                    @endforeach
                </ul>
                @if ($import->error_count > $errorRows->count())
                    <p class="text-sm mt-1">{{ __('imports.more_errors', ['n' => Display::number($import->error_count - $errorRows->count())]) }}</p>
                @endif
            </div>
            <div class="flex flex-wrap gap-2 mb-4">
                <a href="{{ route('panel.imports.create', ['kind' => $import->kind]) }}" class="btn-primary">{{ __('imports.upload_again') }}</a>
                <a href="{{ route('panel.imports.columns', $import) }}" class="btn-secondary">{{ __('imports.change_columns') }}</a>
            </div>
        @elseif ($import->canConfirm())
            <form method="POST" action="{{ route('panel.imports.confirm', $import) }}" class="card mb-4">
                @csrf
                <input type="hidden" name="preview_token" value="{{ $import->preview_token }}">
                <p class="text-sm text-gray-700">{{ __('imports.confirm_text.'.$import->kind, ['n' => Display::number($import->row_count), 'create' => Display::number($import->create_count), 'date' => Display::date($import->opening_date)]) }}</p>
                <p class="help">{{ __('imports.confirm_help', ['minutes' => Display::number((int) ImportSettings::get('preview_minutes')), 'days' => Display::number((int) ImportSettings::get('undo_days'))]) }}</p>
                <div class="flex flex-wrap gap-2 mt-3">
                    <button type="submit" class="btn-primary">{{ __('imports.confirm') }}</button>
                    <a href="{{ route('panel.imports.columns', $import) }}" class="btn-secondary">{{ __('imports.change_columns') }}</a>
                </div>
            </form>
        @else
            <form method="POST" action="{{ route('panel.imports.recheck', $import) }}" class="card mb-4">
                @csrf
                <p class="text-sm text-gray-700">{{ __('imports.preview_old') }}</p>
                <button type="submit" class="btn-primary mt-3">{{ __('imports.check_again') }}</button>
            </form>
        @endif
    @elseif ($import->status === Import::DONE)
        <section class="card mb-4">
            <h2 class="font-semibold mb-2">{{ __('imports.result_title') }}</h2>
            <ul class="text-sm text-gray-700 space-y-1">
                @if ($import->kind === 'listings')
                <li>{{ __('imports.made.listings', ['n' => Display::number(count($created['listings'] ?? []))]) }}@allowed('commerce.seller.listing.view') · <a href="{{ route('panel.online_listings.index') }}" class="btn-link !px-0">{{ __('online_listings.title') }}</a>@endallowed</li>
                @else
                <li>{{ __('imports.made.items', ['n' => Display::number(count($created['items'] ?? []))]) }}</li>
                <li>{{ __('imports.made.parties', ['n' => Display::number(count($created['parties'] ?? []))]) }}</li>
                @endif
                @foreach ($vouchers as $voucher)
                    <li>{{ __('imports.made.voucher') }}: <a href="{{ route('panel.vouchers.show', $voucher) }}" class="btn-link !px-0 font-mono">{{ $voucher->number }}</a>@if ($voucher->isReversed()) ({{ __('vouchers.options.status.reversed') }})@endif</li>
                @endforeach
                @foreach ($papers as $paper)
                    <li>{{ __('imports.made.paper') }}: <a href="{{ route('panel.stock.paper', $paper) }}" class="btn-link !px-0 font-mono">{{ $paper->number }}</a>@if ($paper->isReversed()) ({{ __('vouchers.options.status.reversed') }})@endif</li>
                @endforeach
            </ul>
            <p class="text-xs text-gray-500 mt-2">{{ __('imports.confirmed_by', ['date' => Display::date($import->confirmed_at), 'name' => $import->confirmer?->name ?? '—']) }}</p>
        </section>

        @allowed('core.security.import.reverse')
            @if ($import->withinUndoWindow())
                @if ($blockers !== [])
                    <p class="alert-error mb-4" role="alert">{{ __('imports.cannot_undo', ['list' => implode(', ', array_slice($blockers, 0, (int) ImportSettings::get('blocker_list_max'))).(count($blockers) > (int) ImportSettings::get('blocker_list_max') ? ' …' : '')]) }}</p>
                @else
                    <form method="POST" action="{{ route('panel.imports.undo', $import) }}" class="card mb-4 max-w-2xl" novalidate>
                        @csrf
                        <h2 class="font-semibold mb-1">{{ __('imports.undo_title') }}</h2>
                        <p class="text-sm text-gray-600 mb-3">{{ __($import->kind === 'listings' ? 'imports.undo_text_listings' : 'imports.undo_text', ['date' => Display::date($import->undoUntil())]) }}</p>
                        <x-form.textarea name="reason" :label="__('imports.fields.reason')" minlength="{{ $reasonMin }}" maxlength="{{ $reasonMax }}" required />
                        <button type="submit" class="btn-danger mt-3">{{ __('imports.undo') }}</button>
                    </form>
                @endif
            @else
                <p class="text-sm text-gray-600 mb-4">{{ __('imports.undo_closed', ['days' => Display::number((int) ImportSettings::get('undo_days'))]) }}</p>
            @endif
        @endallowed
    @elseif ($import->status === Import::UNDONE)
        <p class="card mb-4 text-sm text-gray-700">{{ __('imports.undone_text', ['date' => Display::date($import->undone_at), 'reason' => $import->undo_reason]) }}@if (! empty($created['kept_listings'])) {{ __('imports.kept_listings', ['n' => Display::number(count($created['kept_listings']))]) }}@endif</p>
    @endif

    <section>
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
            <h2 class="text-sm font-semibold text-gray-700">{{ __('imports.rows_title') }}</h2>
            <nav class="flex flex-wrap gap-2 text-sm" aria-label="{{ __('imports.filter') }}">
                <a href="{{ route('panel.imports.show', $import) }}" class="btn-link !px-0 @if ($only === null) font-semibold @endif">{{ __('imports.filter_all') }}</a>
                @foreach (['error', 'create', 'ok'] as $r)
                    <a href="{{ route('panel.imports.show', [$import, 'only' => $r]) }}" class="btn-link !px-0 @if ($only === $r) font-semibold @endif">{{ __('imports.results.'.$r) }}</a>
                @endforeach
            </nav>
        </div>

        @if ($rows->isEmpty())
            <p class="card text-gray-600">{{ __('ui.no_match') }}</p>
        @else
            <div class="space-y-2 sm:hidden">
                @foreach ($rows as $row)
                    <div class="card !p-3">
                        <p class="text-xs text-gray-500">{{ __('imports.row') }} {{ Display::number($row->row_no) }}
                            @if ($row->result) · <span class="inline-block rounded-full px-2 py-0.5 {{ $tone[$row->result] ?? '' }}">{{ __('imports.results.'.$row->result) }}</span>@endif
                        </p>
                        <p class="text-sm text-gray-900">
                            @foreach ($handler->columns() as $column => $required)
                                @php $index = ((array) $import->column_map)[$column] ?? null; @endphp
                                @if ($index !== null && (((array) $row->cells)[$index] ?? '') !== '')
                                    <span class="text-gray-500">{{ $handler->label($column) }}:</span> {{ ((array) $row->cells)[$index] }}@if (! $loop->last) · @endif
                                @endif
                            @endforeach
                        </p>
                        @foreach ((array) $row->errors as $error)
                            <p class="text-xs text-red-700">{{ $error['label'] ?? $error['field'] }} — {{ $error['message'] }}</p>
                        @endforeach
                        @if ($row->note)<p class="text-xs text-gray-600">{{ $row->note }}</p>@endif
                    </div>
                @endforeach
            </div>

            <div class="card overflow-x-auto p-0 hidden sm:block">
                <table class="table text-sm">
                    <thead>
                        <tr>
                            <th>{{ __('imports.row') }}</th>
                            @foreach ($handler->columns() as $column => $required)
                                <th>{{ $handler->label($column) }}</th>
                            @endforeach
                            <th>{{ __('imports.result') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>{{ Display::number($row->row_no) }}</td>
                                @foreach ($handler->columns() as $column => $required)
                                    @php $index = ((array) $import->column_map)[$column] ?? null; @endphp
                                    <td class="whitespace-nowrap">{{ $index === null ? '' : (((array) $row->cells)[$index] ?? '') }}</td>
                                @endforeach
                                <td>
                                    @if ($row->result)<span class="inline-block rounded-full px-2 py-0.5 text-xs {{ $tone[$row->result] ?? '' }}">{{ __('imports.results.'.$row->result) }}</span>@endif
                                    @foreach ((array) $row->errors as $error)
                                        <p class="text-xs text-red-700">{{ $error['label'] ?? $error['field'] }} — {{ $error['message'] }}</p>
                                    @endforeach
                                    @if ($row->note)<p class="text-xs text-gray-600">{{ $row->note }}</p>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $rows->links() }}</div>
        @endif
    </section>
</x-layouts.panel>
