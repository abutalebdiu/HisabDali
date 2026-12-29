{{-- M76.01 One serial: its state and steps, moving, "comes again", cancelling, SMS and fee. Needs $serial, $names, $record, $send, $sms, $today, $key, $fees, $about. Added by hand (batch 44). --}}
@php
    use App\Modules\ChamberSerials\Models\ChamberSerial; use App\Modules\ChamberSerials\Support\Hours; use App\Support\Display; $w = fn (string $k, array $v = []) => __('chamber_serials.'.$k, $v); $s = $serial; $p = $s->patient;
    $clock = fn ($at) => $at === null ? null : Hours::clock($at->timezone('Asia/Dhaka')->format('H:i')); $day = $s->day->toDateString(); $steps = $day > $today ? [] : (['booked' => ['waiting', 'in', 'absent'], 'waiting' => ['in', 'done', 'absent'], 'in' => ['done', 'waiting'], 'absent' => ['waiting']][$s->state] ?? []);
    $movable = in_array($s->state, ['booked', 'waiting', 'absent'], true); $was = old('what');
@endphp
<x-layouts.panel :title="$s->plain()">
    <p class="mb-2 text-sm"><a href="{{ $day > $today ? route('panel.chamber_serials.book', ['day' => $day]) : route('panel.chamber_serials.index', $day === $today ? [] : ['day' => $day]) }}" class="btn-link !px-0">← {{ Hours::dayText($day) }}</a></p>
    <h1 class="text-2xl font-semibold">{{ $s->label() }}</h1>
    <p class="mb-3 text-gray-600">{{ implode(' · ', array_filter([$s->placeName(), $w('kinds.'.$s->kind), $w('states.'.$s->state).($s->why ? ' ('.$w('why.'.$s->why).')' : ''), $s->from_time !== '' ? $w('sitting_from', ['time' => Hours::clock($s->from_time)]) : null, $about && $s->isOpen() ? $w('about', ['time' => Hours::clock($about)]) : null])) }}</p>
    @foreach (['form', 'sms'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <div class="max-w-2xl space-y-4">
        @if ($p !== null && $names && ! $p->isWiped())<p class="card"><a href="{{ route('panel.chamber_patients.show', $p) }}" class="font-medium underline">{{ $p->name() }}</a> <span class="text-sm text-gray-600">· {{ $p->plain() }}</span></p>@endif
        <section class="card space-y-3">
            <p class="text-sm text-gray-600">{{ implode(' · ', array_filter([$s->by_phone ? $w('by_phone') : null, $s->came_at ? $w('at.came', ['time' => $clock($s->came_at)]) : null, $s->in_at ? $w('at.in', ['time' => $clock($s->in_at)]) : null, $s->done_at ? $w('at.done', ['time' => $clock($s->done_at)]) : null])) ?: $w('at.none') }}</p>
            @if ($record)<div class="flex flex-wrap gap-2">@foreach ($steps as $to)<form method="POST" action="{{ route('panel.chamber_serials.step', $s) }}">@csrf<input type="hidden" name="to" value="{{ $to }}"><button type="submit" class="{{ $loop->first ? 'btn-primary' : 'btn-secondary' }} !py-3">{{ $w('to.'.$to) }}</button></form>@endforeach
                @if ($s->before !== null)<form method="POST" action="{{ route('panel.chamber_serials.undo', $s) }}">@csrf<button type="submit" class="btn-link !py-3">{{ $w('undo') }}</button></form>@endif</div>@endif
            <div>@includeIf('chamber_fees::partials.of_serial', ['serial' => $s, 'fees' => $fees])</div>
            @if ($send && $p !== null && in_array($s->state, ['booked', 'waiting'], true) && $day >= $today)<p class="text-sm">@if (($sms['given'] ?? null) === 'sent'){{ $w('sms_sent') }}@else<a href="{{ route('panel.chamber_serials.sms', $s) }}" class="btn-link !px-0">{{ $w('sms_do') }}</a>@endif</p>@endif
        </section>
        @if ($s->follows)<p class="card text-sm">{{ $w('follows') }}: <a href="{{ route('panel.chamber_serials.show', $s->follows) }}" class="underline">{{ $s->follows->plain() }}</a></p>@endif
        @if ($s->state === ChamberSerial::DONE)
            <section class="card"><h2 class="font-semibold">{{ $w('again') }}</h2>
                @foreach ($s->followedBy->where('state', '!=', 'cancelled') as $f)<p class="text-sm"><a href="{{ route('panel.chamber_serials.show', $f) }}" class="underline">{{ $f->plain() }}</a> · {{ $w('states.'.$f->state) }}</p>@endforeach
                @if ($record)<form method="POST" action="{{ route('panel.chamber_serials.again', $s) }}" class="mt-2 space-y-3" novalidate>@csrf<input type="hidden" name="what" value="again"><input type="hidden" name="form_key" value="{{ $key }}">@include('chamber_serials::partials.later', ['mine' => $was === 'again', 'do' => $w('again_do')])</form>@endif</section>
        @endif
        @if ($record && $movable)<details class="card" @if ($was === 'move') open @endif><summary class="cursor-pointer font-medium">{{ $w('move') }}</summary>
            <form method="POST" action="{{ route('panel.chamber_serials.move', $s) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="what" value="move"><input type="hidden" name="form_key" value="{{ $key }}"><p class="text-sm text-gray-600">{{ $w('move_help') }}</p>@include('chamber_serials::partials.later', ['mine' => $was === 'move', 'do' => $w('move_do')])</form></details>@endif
        @if ($record && $s->state !== ChamberSerial::CANCELLED)<details class="card" @if ($errors->has('why')) open @endif><summary class="cursor-pointer text-red-700">{{ $w('cancel') }}</summary>
            <form method="POST" action="{{ route('panel.chamber_serials.cancel', $s) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.select name="why" :label="$w('fields.why')" :options="$w('why')" required /><button type="submit" class="btn-danger">{{ $w('cancel') }}</button></form></details>@endif
    </div>
</x-layouts.panel>
