{{-- M13.16 Which row has the headings and which column is what, already guessed, with the first rows to look at. Added by hand (batch 15). --}}
@php
    use App\Modules\BankRecon\Support\StatementReader;
    use App\Support\Display;
    $width = max(array_map('count', $rows));
    $choices = [];
    for ($i = 0; $i < $width; $i++) {
        $name = trim((string) ($rows[$header][$i] ?? ''));
        $choices[(string) $i] = ($name !== '' ? $name : '-').' ('.__('imports.column_n', ['n' => Display::number($i + 1)]).')';
    }
    $rowChoices = [];
    foreach ($rows as $no => $cells) {
        $rowChoices[$no] = Display::number($no).': '.mb_strimwidth(implode(' | ', array_filter($cells, fn ($c) => $c !== '')), 0, 70, '…');
    }
@endphp
<x-layouts.panel :title="__('bank_recons.columns.title')">
    <a href="{{ route('panel.bank_recon.show', $recon) }}" class="btn-link !px-0 text-sm">← {{ $recon->account?->label() }} · {{ $recon->periodText() }}</a>
    <h1 class="text-xl font-semibold mt-1 mb-1">{{ __('bank_recons.columns.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl"><span class="break-all">{{ $recon->file_name }}</span> · {{ __('imports.rows_n', ['n' => Display::number($count)]) }}. {{ __('bank_recons.columns.intro') }}</p>

    <form method="GET" action="{{ route('panel.bank_recon.columns', $recon) }}" class="card max-w-2xl mb-4">
        <label for="header" class="label">{{ __('bank_recons.columns.header') }}</label>
        <div class="flex gap-2">
            <select id="header" name="header" class="input" onchange="this.form.submit()">
                @foreach ($rowChoices as $no => $text)
                    <option value="{{ $no }}" @selected($no === $header)>{{ $text }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="btn-secondary">{{ __('bank_recons.columns.use') }}</button></noscript>
        </div>
        <p class="help">{{ __('bank_recons.columns.header_help') }}</p>
    </form>

    <form method="POST" action="{{ route('panel.bank_recon.read', $recon) }}" class="card max-w-2xl" novalidate>
        @csrf
        <input type="hidden" name="header" value="{{ $header }}">
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach (StatementReader::COLUMNS as $column)
                <x-form.select name="map[{{ $column }}]" :label="__('bank_recons.columns.names.'.$column).($column === 'date' ? ' *' : '')" :value="isset($map[$column]) ? (string) $map[$column] : ''" :options="$choices" :help="__('bank_recons.columns.help.'.$column)" />
            @endforeach
        </div>
        @error('map')<p class="error mt-2">{{ $message }}</p>@enderror
        <div class="flex gap-2 mt-6">
            <button type="submit" class="btn-primary">{{ __('bank_recons.columns.read') }}</button>
            <button type="submit" form="drop-file" class="btn-secondary">{{ __('bank_recons.columns.drop') }}</button>
        </div>
    </form>
    <form id="drop-file" method="POST" action="{{ route('panel.bank_recon.drop', $recon) }}">@csrf @method('DELETE')</form>

    <h2 class="text-sm font-semibold text-gray-700 mt-6 mb-2">{{ __('bank_recons.columns.sample') }}</h2>
    <div class="card overflow-x-auto p-0">
        <table class="table text-sm">
            @foreach ($sample as $no => $cells)
                <tr @class(['font-semibold bg-gray-50' => $no === $header])>
                    <td class="text-gray-500">{{ Display::number($no) }}</td>
                    @for ($i = 0; $i < $width; $i++)<td class="whitespace-nowrap">{{ $cells[$i] ?? '' }}</td>@endfor
                </tr>
            @endforeach
        </table>
    </div>
</x-layouts.panel>
