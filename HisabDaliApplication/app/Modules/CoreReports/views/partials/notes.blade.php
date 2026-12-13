{{--
    M23.02 Notes above a report table. Added by hand.
    Include: @include('core_reports::partials.notes', ['notes' => [['tone' => 'info'|'warn'|'ok', 'text' => ...], ...]])
--}}
@foreach ($notes as $n)
    @if (($n['text'] ?? '') !== '')
        <p @class([
            'text-sm rounded-lg px-3 py-2 mb-3 border',
            'text-amber-800 bg-amber-50 border-amber-200' => $n['tone'] === 'warn',
            'text-emerald-800 bg-emerald-50 border-emerald-200' => $n['tone'] === 'ok',
            'text-gray-700 bg-gray-50 border-gray-200' => $n['tone'] === 'info',
        ]) @if ($n['tone'] === 'warn') role="status" @endif>{{ $n['text'] }}</p>
    @endif
@endforeach
