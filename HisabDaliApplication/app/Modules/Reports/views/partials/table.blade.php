{{--
    M23.06 Report table (shared). Added by hand.
    Include: @include('reports::partials.table', ['columns' => [...], 'rows' => [...], 'totals' => [...]|null, 'money' => bool])
    columns: list of ['key', 'label', 'money' => bool, 'align' => 'left'|'right', 'plain' => bool]
    (plain: the text is written for the reader already, its digits stay, as in a flat "A2");
    rows and totals: display-ready strings. Without the money permission the
    money columns are left out and MSG-M23.06-08 shows once above the table.
    Phone: one card per row (first column as the title); wider screens: a table.
    Optional: 'empty' => text when there is no row (default reports.no_rows),
    'links' => [row index => url] to make the first cell a link,
    'hadMoney' => true when the caller has already taken the money columns out.
--}}
@php
    use App\Support\Display;

    $money = $money ?? true;
    $hadMoney = $hadMoney ?? collect($columns)->contains(fn ($c) => $c['money'] ?? false);
    $cols = array_values(array_filter($columns, fn ($c) => $money || ! ($c['money'] ?? false)));
    $rows = is_array($rows) ? $rows : iterator_to_array($rows, false);
    $first = $cols[0]['key'] ?? null;
    $rest = array_slice($cols, 1);
    $links = $links ?? [];
    $right = fn ($c) => ($c['align'] ?? (($c['money'] ?? false) ? 'right' : 'left')) === 'right';
    $cell = fn ($v, $c = []) => is_string($v) ? (($c['plain'] ?? false) ? $v : Display::digits($v)) : Display::number($v);
@endphp

@if (! $money && $hadMoney)
    <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 mb-3">{{ __('reports.money_hidden') }}</p>
@endif

@if ($rows === [])
    <p class="card text-gray-600 mb-4">{{ $empty ?? __('reports.no_rows') }}</p>
@else
    <ul class="grid gap-2 mb-4 sm:hidden">
        @foreach ($rows as $i => $row)
            <li class="card !p-3">
                <p class="font-medium truncate">
                    @if (isset($links[$i]))<a href="{{ $links[$i] }}" class="hover:underline">{{ $cell($row[$first] ?? '', $cols[0] ?? []) }}</a>@else{{ $cell($row[$first] ?? '', $cols[0] ?? []) }}@endif
                </p>
                <dl class="mt-1 grid grid-cols-2 gap-x-3 gap-y-0.5 text-sm">
                    @foreach ($rest as $c)
                        <dt class="text-gray-500">{{ $c['label'] }}</dt>
                        <dd @class(['text-right' => $right($c)])>{{ $cell($row[$c['key']] ?? '', $c) }}</dd>
                    @endforeach
                </dl>
            </li>
        @endforeach
        @if ($totals)
            <li class="card !p-3 bg-gray-50">
                <p class="font-semibold">{{ __('reports.total') }}</p>
                <dl class="mt-1 grid grid-cols-2 gap-x-3 gap-y-0.5 text-sm font-medium">
                    @foreach ($rest as $c)
                        @if (($totals[$c['key']] ?? '') !== '')
                            <dt class="text-gray-500">{{ $c['label'] }}</dt>
                            <dd @class(['text-right' => $right($c)])>{{ $cell($totals[$c['key']]) }}</dd>
                        @endif
                    @endforeach
                </dl>
            </li>
        @endif
    </ul>

    <div class="card !p-0 overflow-x-auto mb-4 hidden sm:block">
        <table class="table">
            <thead>
                <tr>
                    @foreach ($cols as $c)
                        <th @class(['!text-right' => $right($c)])>{{ $c['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $i => $row)
                    <tr>
                        @foreach ($cols as $j => $c)
                            <td @class(['text-right whitespace-nowrap' => $right($c)])>
                                @if ($j === 0 && isset($links[$i]))<a href="{{ $links[$i] }}" class="hover:underline">{{ $cell($row[$c['key']] ?? '', $c) }}</a>@else{{ $cell($row[$c['key']] ?? '', $c) }}@endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                @if ($totals)
                    <tr class="font-semibold bg-gray-50">
                        @foreach ($cols as $j => $c)
                            <td @class(['text-right whitespace-nowrap' => $right($c)])>{{ $j === 0 && ($totals[$c['key']] ?? '') === '' ? __('reports.total') : $cell($totals[$c['key']] ?? '') }}</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
@endif
