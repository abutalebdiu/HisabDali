{{-- M68.05 One hire: days, things, what came back, the money, the next step. Needs what GearHireController::show gives. Added by hand (batch 41). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $record = Access::allows('service.events.hire.record'); $boss = Access::allows('service.events.hire.manage'); $row = 'flex justify-between gap-3'; $late = $hire->lateDays(); $settled = $hire->state === 'out' && $hire->isSettled();
    $plain = fn (int $p) => rtrim(rtrim(Money::toTaka($p), '0'), '.'); $names = $hire->lines->keyBy('id'); $stand = $hire->backs->whereNull('undone_at');
@endphp
<x-layouts.panel :title="$hire->customer()">
    <a href="{{ route('panel.gear_hires.index', ['tab' => $hire->state]) }}" class="btn-link !px-0">← {{ __('gear_hires.title') }}</a>
    <div class="mb-4 flex max-w-3xl flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $hire->customer() }}</h1><p class="text-sm text-gray-600">{{ Display::digits($hire->code()) }}</p></div>@include('gear_hires::partials.state')</div>
    <div class="max-w-3xl space-y-4">
        @if ($hire->cancel_reason)<p class="card text-sm">{{ __('gear_hires.show.cancelled', ['reason' => $hire->cancel_reason]) }}</p>@endif
        @if ($late > 0)<p class="card font-medium text-rose-700">{{ __('gear_hires.show.late', ['n' => Display::number($late)]) }}</p>@endif
        @if ($settled)<p class="card text-sm">{{ __('gear_hires.show.settled') }}</p>@endif
        <div class="flex flex-wrap gap-2">
            @if ($record && $hire->state === 'promised')<a href="{{ route('panel.gear_hires.give', $hire) }}" class="btn-primary">{{ __('gear_hires.show.give') }}</a>@endif
            @if ($boss && $settled)<a href="{{ route('panel.gear_hires.bill', $hire) }}" class="btn-primary">{{ __('gear_hires.show.bill') }}</a>@endif
            @if ($record && $hire->isOpen())<a href="{{ route('panel.gear_hires.edit', $hire) }}" class="btn-secondary">{{ __('gear_hires.show.change') }}</a>@endif
            <a href="{{ route('panel.gear_hires.sheet', $hire) }}" class="btn-secondary">{{ __('gear_hires.show.sheet') }}</a>
        </div>
        <section class="card"><dl class="space-y-1">
            <div class="{{ $row }}"><dt class="text-gray-600">{{ __('gear_hires.fields.out_on') }}</dt><dd class="font-semibold">{{ Display::date($hire->out_on) }}@if ($hire->gone_on && $hire->gone_on->ne($hire->out_on)) ({{ __('gear_hires.show.gone', ['day' => Display::date($hire->gone_on)]) }})@endif</dd></div>
            <div class="{{ $row }}"><dt class="text-gray-600">{{ __('gear_hires.fields.back_on') }}</dt><dd class="font-semibold">{{ Display::date($hire->back_on) }}</dd></div>
            <div class="{{ $row }}"><dt class="text-gray-600">{{ __('gear_hires.fields.days') }}</dt><dd>{{ Display::number($hire->days) }}</dd></div>
            @if ($hire->place)<div class="{{ $row }}"><dt class="text-gray-600">{{ __('gear_hires.fields.place') }}</dt><dd class="text-right">{{ $hire->place }}</dd></div>@endif
        </dl>@if ($hire->note)<p class="mt-2 whitespace-pre-line text-sm">{{ $hire->note }}</p>@endif @if ($hire->short_words)<p class="mt-2 text-sm text-amber-800">{{ __('gear_hires.show.short', ['words' => $hire->short_words]) }}</p>@endif</section>

        <section class="card !p-0"><h2 class="px-4 pt-3 font-semibold">{{ __('gear_hires.show.things') }}</h2><ul class="divide-y divide-gray-100">
            @foreach ($hire->lines as $line)<li class="px-4 py-3"><p class="{{ $row }}"><span class="font-medium">{{ $line->name }} · {{ $line->shown($line->count()) }}</span><span class="shrink-0">{{ Money::show($line->paisa) }}</span></p>
                <p class="text-sm text-gray-600">{{ __('gear_hires.show.rate_'.$line->rent_by, ['sum' => Money::show($line->rate_paisa), 'n' => Display::number($hire->days)]) }}@if ($line->out_qty !== null && $line->out_qty < $line->qty) · {{ __('gear_hires.give.promised', ['n' => $line->shown($line->qty)]) }}@endif</p>
                @if ($line->out_qty !== null)<p class="text-sm">{{ implode(' · ', array_filter([$line->whole ? __('gear_hires.show.whole', ['n' => Display::number($line->whole)]) : null, $line->broken ? __('event_gears.use.broken', ['n' => Display::number($line->broken)]) : null, $line->missing ? __('event_gears.use.missing', ['n' => Display::number($line->missing)]) : null, $line->still() ? __('gear_hires.show.still', ['n' => Display::number($line->still())]) : null, $line->damage_paisa ? __('gear_hires.show.damage', ['sum' => Money::show($line->damage_paisa)]) : null])) }}</p>@endif</li>@endforeach
            @if ($hire->carry_paisa > 0 || $hire->carry_words)<li class="{{ $row }} px-4 py-3"><span>{{ $hire->carry_words ?? __('gear_hires.lines.carry') }}</span><span>{{ Money::show($hire->carry_paisa) }}</span></li>@endif
            @if ($hire->late_paisa > 0)<li class="{{ $row }} px-4 py-3"><span>{{ __('gear_hires.lines.late') }}</span><span>{{ Money::show($hire->late_paisa) }}</span></li>@endif
            @if ($hire->discount_paisa > 0)<li class="{{ $row }} px-4 py-3"><span>{{ __('gear_hires.show.discount') }}</span><span>- {{ Money::show($hire->discount_paisa) }}</span></li>@endif
        </ul></section>

        @if ($record && $hire->state === 'out' && ! $settled)
            <form method="POST" action="{{ route('panel.gear_hires.came', $hire) }}" class="card" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
                <h2 class="font-semibold">{{ __('gear_hires.came.title') }}</h2><p class="help">{{ __('gear_hires.came.help') }}</p>@error('counts')<p class="error">{{ $message }}</p>@enderror
                <button type="submit" name="rest" value="1" class="btn-primary my-3 w-full sm:w-auto">{{ __('gear_hires.came.rest') }}</button>
                @foreach ($hire->lines as $line) @if ($line->still() > 0)<div class="mt-2 border-t border-gray-100 pt-2"><p class="{{ $row }}"><span class="font-medium">{{ $line->name }}</span><span class="text-sm text-gray-600">{{ __('gear_hires.show.still', ['n' => Display::number($line->still())]) }}</span></p>
                    <div class="mt-1 grid grid-cols-3 gap-2">@foreach (['whole', 'broken', 'missing'] as $k)<x-form.number :name="'came['.$line->id.']['.$k.']'" :label="__('gear_hires.fields.'.$k)" :decimals="0" />@endforeach</div>@error('counts.'.$line->id.'.whole')<p class="error">{{ $message }}</p>@enderror</div>@endif @endforeach
                <div class="mt-3 grid grid-cols-2 gap-3"><x-form.date name="day" :label="__('gear_hires.fields.day')" :value="$today" /><x-form.text name="words" :label="__('gear_hires.fields.words')" maxlength="200" /></div>
                <button type="submit" class="btn-secondary mt-3">{{ __('gear_hires.came.save') }}</button></form>
        @endif

        @include('gear_hires::partials.money')

        @if ($hire->backs->isNotEmpty())<section class="card text-sm"><h2 class="font-semibold">{{ __('gear_hires.came.log') }}</h2><ul class="mt-2 divide-y divide-gray-100">@foreach ($hire->backs as $back)<li @class(['py-2', 'text-gray-500 line-through' => $back->undone_at])>{{ Display::date($back->day) }}: {{ collect($back->counts)->map(fn ($c, $id) => ($names->get($id)?->name ?? '').' '.implode(', ', array_filter([$c[0] ? __('gear_hires.show.whole', ['n' => Display::number($c[0])]) : null, $c[1] ? __('event_gears.use.broken', ['n' => Display::number($c[1])]) : null, $c[2] ? __('event_gears.use.missing', ['n' => Display::number($c[2])]) : null])))->implode('; ') }}@if ($back->words) · {{ $back->words }}@endif @if ($back->creator)<span class="text-xs text-gray-600">· {{ $back->creator->name }}</span>@endif</li>@endforeach</ul>
            @if ($boss && $hire->state === 'out' && $stand->isNotEmpty())<form method="POST" action="{{ route('panel.gear_hires.not_came', $hire) }}" class="mt-2">@csrf<button type="submit" class="btn-link !px-0 text-gray-600">{{ __('gear_hires.came.undo') }}</button></form>@endif</section>@endif

        <section class="space-y-1 text-sm text-gray-600">@if ($hire->creator)<p>{{ __('gear_hires.show.by', ['name' => $hire->creator->name, 'day' => Display::date($hire->created_at->setTimezone('Asia/Dhaka'))]) }}</p>@endif
            <p><a href="{{ route('panel.gear_hires.party', $hire->party_id) }}" class="btn-link !px-0">{{ __('gear_hires.show.customer') }}</a></p>
            @if ($boss && $hire->state === 'out' && $stand->isEmpty())<form method="POST" action="{{ route('panel.gear_hires.not_given', $hire) }}">@csrf<button type="submit" class="btn-link !px-0">{{ __('gear_hires.show.not_given') }}</button></form>@endif
            @if ($boss && $hire->state === 'promised')<p><a href="{{ route('panel.gear_hires.cancel', $hire) }}" class="btn-link !px-0 text-rose-700">{{ __('gear_hires.show.cancel') }}</a></p>@endif</section>
    </div>
</x-layouts.panel>
