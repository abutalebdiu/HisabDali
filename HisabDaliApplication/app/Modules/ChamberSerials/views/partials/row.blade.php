{{-- M76.01 One serial in a list, with the buttons of its state. Needs $serial, $names, $record, $fees, $sms, $minutes, $today. Added by hand (batch 44). --}}
@php
    use App\Modules\ChamberSerials\Support\Hours; use App\Modules\ChamberSerials\Support\Serials; use App\Support\Display; $w = fn (string $k, array $v = []) => __('chamber_serials.'.$k, $v); $s = $serial; $about = $s->isOpen() ? Serials::about($s, $minutes) : null;
    $steps = ['booked' => ['waiting', 'absent'], 'waiting' => ['in', 'absent'], 'in' => ['done'], 'absent' => ['waiting']][$s->state] ?? []; $who = $names && $s->patient !== null && ! $s->patient->isWiped() ? $s->patient->name() : null;
@endphp
<li class="px-4 py-3"><div class="flex items-start justify-between gap-3">
    <a href="{{ route('panel.chamber_serials.show', $s) }}" class="flex items-start gap-3"><span class="min-w-10 text-2xl font-semibold leading-8">{{ Display::number($s->number) }}</span>
        <span>@if ($who !== null)<span class="block font-medium">{{ $who }}</span>@endif<span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$w('kinds.'.$s->kind), $w('states.'.$s->state), $s->by_phone && $s->state === 'booked' ? $w('came.phone') : null, $about ? $w('about', ['time' => Hours::clock($about)]) : null, ($sms[(string) $s->getKey()]['given'] ?? null) === 'sent' ? $w('sms_sent') : null])) }}</span></span></a>
    <div class="flex shrink-0 flex-wrap items-center justify-end gap-2">@if ($record && $s->day->toDateString() <= $today)@foreach ($steps as $to)<form method="POST" action="{{ route('panel.chamber_serials.step', $s) }}">@csrf<input type="hidden" name="to" value="{{ $to }}"><button type="submit" class="{{ $to === 'absent' ? 'btn-link !px-1 text-sm' : 'btn-secondary text-sm' }}">{{ $w('to.'.$to) }}</button></form>@endforeach @endif
        @includeIf('chamber_fees::partials.of_serial', ['serial' => $s, 'fees' => $fees])</div></div></li>
