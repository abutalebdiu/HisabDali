{{-- M46.05 One paper in a list: whom, what, how many are still there, until when. No price. Needs $work (party, rows.job, rows.backs). Added by hand (batch 29). --}}
@php use App\Support\Display; $late = $work->isLate(); @endphp
<li><a href="{{ route('panel.press_outside.show', $work) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
    <span class="min-w-0"><span class="block break-words font-medium">{{ $work->party->name }}</span>
        @foreach ($work->rows as $r)<span class="block break-words text-sm text-gray-700">{{ $r->what }}@if ($r->job), {{ $r->job->name }}@endif: {{ __('press_outside.pieces', ['n' => Display::quantity($r->sent)]) }}@if ($r->open() > 0 && $r->open() < $r->sent) ({{ __('press_outside.open', ['n' => Display::quantity($r->open())]) }})@endif</span>@endforeach
        <span class="block text-xs text-gray-600">{{ $work->number() }} · {{ Display::date($work->day) }}</span></span>
    <span class="shrink-0 text-right text-sm">@if ($work->isOut())@if ($work->due_on)<span @class(['block', 'font-medium text-red-700' => $late])>{{ __($late ? 'press_outside.late' : 'press_outside.due', ['date' => Display::date($work->due_on)]) }}</span>@endif @else<span class="block text-gray-600">{{ $work->stateLabel() }}</span>@endif</span>
</a></li>
