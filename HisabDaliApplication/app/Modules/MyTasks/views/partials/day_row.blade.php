{{-- M56 One row of the page of today, whatever module it comes from; a task can be ticked here. Needs $r (Support\Today::rows), $may, $label (kind in words), $late. Added by hand (batch 34). --}}
@php use App\Modules\MyTasks\Support\Board; $meta = array_filter([$late ? __('my_day.since', ['day' => Board::dayLabel($r['day'])]) : null, Board::timeLabel($r['time']), $label]); @endphp
<li class="flex items-center gap-3 px-3 py-3 sm:px-4">
    @if ($may && isset($r['task']) && (! $r['regular'] || $r['day'] <= \App\Modules\MyTasks\Support\TaskSettings::today()))
        <form method="POST" action="{{ route('panel.my_tasks.done', $r['task']) }}">@csrf<input type="hidden" name="from" value="day">@if ($r['regular'])<input type="hidden" name="day" value="{{ $r['day'] }}">@endif
            <button type="submit" class="flex h-11 w-11 items-center justify-center rounded-full border-2 border-emerald-600 text-lg text-emerald-700 hover:bg-emerald-50" aria-label="{{ __('my_tasks.press.done') }}: {{ $r['title'] }}" title="{{ __('my_tasks.press.done') }}">✓</button></form>
    @endif
    <a href="{{ $r['url'] }}" class="min-w-0 flex-1"><span class="block break-words text-base font-medium">{{ $r['title'] }}</span>@if ($meta)<span @class(['block text-sm', 'text-amber-800' => $late, 'text-gray-600' => ! $late])>{{ implode(' · ', $meta) }}</span>@endif</a>
</li>
