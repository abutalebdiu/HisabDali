{{-- M72.03 The figures of a settling, as both sign them. Needs $settling, $l (language) and $show (paisa => words). Added by hand (batch 42). --}}
@php
    $n = fn (string $k) => $settling->figure($k); $s = fn (string $k) => __('brick_dadons.settle.'.$k, [], $l); $t = fn (string $k) => __('brick_dadons.settling.'.$k, [], $l);
    $work = array_filter([$n('before') < 0 ? $s('before_ahead') : $s('before') => $n('before'), $s('earned') => $n('earned'), $s('got') => -$n('got'), $s('off_before') => -$n('off_before'), $s('elsewhere') => -$n('elsewhere')]);
    $after = array_filter([$t('off') => $n('off'), $t('pay') => $n('pay')]);
@endphp
<table class="w-full text-sm">
    @foreach ($work as $label => $paisa)<tr><td>{{ $label }}</td><td class="num text-right tabular-nums">{{ ($paisa < 0 ? '− ' : '').$show(abs($paisa)) }}</td></tr>@endforeach
    <tr class="big font-semibold"><td>{{ $n('owed') < 0 ? $s('had_ahead') : $s('owed') }}</td><td class="num text-right tabular-nums">{{ $show(abs($n('owed'))) }}</td></tr>
    @foreach ($after as $label => $paisa)<tr><td>{{ $label }}</td><td class="num text-right tabular-nums">− {{ $show($paisa) }}</td></tr>@endforeach
    <tr class="big font-semibold"><td>{{ $t('owed_left') }}</td><td class="num text-right tabular-nums">{{ $show($n('owed_left')) }}</td></tr>
</table>
<table class="mt-4 w-full text-sm">
    <tr><td>{{ $s('given') }}</td><td class="num text-right tabular-nums">{{ $show($n('given')) }}</td></tr>
    @if ($n('gone') > 0)<tr><td>{{ $s('gone') }}</td><td class="num text-right tabular-nums">− {{ $show($n('gone')) }}</td></tr>@endif
    @foreach (array_filter([$t('off') => $n('off'), $t('back') => $n('back'), $t('let') => $n('let')]) as $label => $paisa)<tr><td>{{ $label }}</td><td class="num text-right tabular-nums">− {{ $show($paisa) }}</td></tr>@endforeach
    <tr class="big font-semibold"><td>{{ $t('left_after') }}</td><td class="num text-right tabular-nums">{{ $show($n('left_after')) }}</td></tr>
</table>
