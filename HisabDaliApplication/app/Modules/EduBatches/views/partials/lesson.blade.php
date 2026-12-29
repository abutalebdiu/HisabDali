{{-- M74.01 One lesson of a day: hours, batch, room, teacher; off or moved. Needs $l (Lessons::on); $link (show the batch as a link), $manage. No student, no mobile. Added by hand (batch 43). --}}
@php use App\Modules\EduBatches\Support\Lessons; use App\Support\Display; use Carbon\CarbonImmutable; @endphp
<div @class(['text-gray-500' => $l->off])>
    <span @class(['block font-medium', 'line-through' => $l->off])>{{ Lessons::span($l->from, $l->until) }}</span>
    <span class="block">@if ($link ?? true)<a class="underline decoration-gray-300" href="{{ route('panel.coaching_batches.show', $l->batch) }}">{{ $l->group->label() }}</a>@else{{ $l->group->label() }}@endif</span>
    @if (filled($l->room) || $l->teacher)<span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([Lessons::roomText($l->room), $l->teacher?->name])) }}</span>@endif
    @if ($l->off)<span class="block text-sm text-amber-800">{{ __('coaching_batches.off_why', ['why' => $l->why]) }}@if ($l->moved_to) · {{ __('coaching_batches.moved_to', ['day' => Display::date(CarbonImmutable::parse($l->moved_to['day'])), 'time' => Lessons::clock($l->moved_to['from'])]) }}@endif</span>
    @elseif ($l->moved_from)<span class="block text-sm text-emerald-800">{{ __('coaching_batches.moved_from', ['day' => Display::date(CarbonImmutable::parse($l->moved_from))]) }}</span>@endif
    @if (($manage ?? false) && ! $l->moved_from && ! $l->off && $l->batch->isOpen())<a class="btn-link !px-0 text-sm" href="{{ route('panel.coaching_batches.lessons.day', ['lesson' => $l->schedule, 'day' => $l->day]) }}">{{ __('coaching_batches.buttons.day') }}</a>@endif
</div>
