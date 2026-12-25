{{-- M56.03 One open task on one day: a big button to tick it, the task, and what else can be done with it. Needs $r (Board::open), $may, $from; $showDay (default yes). Added by hand (batch 34). --}}
@php
    use App\Modules\MyTasks\Support\Board;
    $t = $r['task'];
    $meta = array_filter([($showDay ?? true) && $r['day'] ? Board::dayLabel($r['day']) : null, Board::timeLabel($r['time']), $r['regular'] ? Board::ruleWords($t->rule, $t->day->toDateString()) : null, $t->content()['list']]);
    $steps = (array) $t->content()['steps'];
    $meta = $steps === [] ? $meta : [...$meta, __('my_tasks.show.steps').' '.\App\Support\Display::number(count(array_filter($steps, fn ($s) => $s[1]))).'/'.\App\Support\Display::number(count($steps))];
@endphp
<li class="px-3 py-3 sm:px-4">
    <div class="flex items-start gap-3">
        @if ($may && ($r['day'] === null || $r['day'] <= \App\Modules\MyTasks\Support\TaskSettings::today() || ! $r['regular']))
            <form method="POST" action="{{ route('panel.my_tasks.done', $t) }}">@csrf<input type="hidden" name="from" value="{{ $from }}">@if ($r['regular'])<input type="hidden" name="day" value="{{ $r['day'] }}">@endif
                <button type="submit" class="flex h-11 w-11 items-center justify-center rounded-full border-2 border-emerald-600 text-lg text-emerald-700 hover:bg-emerald-50" aria-label="{{ __('my_tasks.press.done') }}: {{ $r['title'] }}" title="{{ __('my_tasks.press.done') }}">✓</button></form>
        @endif
        <a href="{{ route('panel.my_tasks.show', $t) }}" class="min-w-0 flex-1 py-1"><strong class="block break-words text-base font-medium">@if ($r['important'])<span class="mr-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-900">{{ __('my_tasks.fields.important') }}</span>@endif{{ $r['title'] }}</strong>
            @if ($meta)<span @class(['block text-sm', 'text-amber-800' => $r['late'], 'text-gray-600' => ! $r['late']])>{{ implode(' · ', $meta) }}</span>@endif</a>
        @if ($may)
            <details class="relative shrink-0"><summary class="cursor-pointer list-none rounded-lg border border-gray-300 px-3 py-2 text-sm">{{ $r['regular'] ? __('my_tasks.press.skip') : __('my_tasks.put_off') }}</summary>
                <div class="absolute right-0 z-10 mt-1 w-44 space-y-1 rounded-lg border border-gray-200 bg-white p-2 shadow">
                    @if ($r['regular'])
                        <form method="POST" action="{{ route('panel.my_tasks.skip', $t) }}">@csrf<input type="hidden" name="from" value="{{ $from }}"><input type="hidden" name="day" value="{{ $r['day'] }}"><button type="submit" class="btn-secondary w-full">{{ __('my_tasks.press.skip') }}</button></form>
                    @else
                        @foreach (['tomorrow', 'week'] as $to)<form method="POST" action="{{ route('panel.my_tasks.put_off', $t) }}">@csrf<input type="hidden" name="from" value="{{ $from }}"><input type="hidden" name="to" value="{{ $to }}"><button type="submit" class="btn-secondary w-full">{{ __('my_tasks.press.'.$to) }}</button></form>@endforeach
                    @endif
                </div></details>
        @endif
    </div>
</li>
