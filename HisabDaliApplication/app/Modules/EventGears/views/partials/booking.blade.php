{{-- M68.05 Own things that go along to an event, on the page of its booking: what is asked and free, out, back. No sum. Needs $booking; reads the rest itself. Added by hand (batch 41). --}}
@php
    use App\Modules\EventGears\Support\GearUses; use App\Support\Access\Access; use App\Support\Display;
    $along = GearUses::page($booking); $uses = $along['uses']; $by = $uses->keyBy('gear_id'); $may = Access::allows('service.events.gear.manage');
    $gone = $uses->whereNotNull('out_at')->whereNull('back_at'); $wait = $uses->whereNull('out_at'); $came = $uses->whereNotNull('back_at');
    $offer = $along['gears']->concat($uses->pluck('gear'))->unique('id')->reject(fn ($g) => $by->get($g->id)?->out_at !== null); $wrong = $errors->hasAny(['gears', 'gears.*', 'short', 'short_words']);
@endphp
@if ($uses->isNotEmpty() || ($along['open'] && $may))
<section class="card" id="gears"><h2 class="font-semibold">{{ __('event_gears.use.title') }}</h2>
    @if ($uses->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('event_gears.use.none') }}</p>
    @else<ul class="mt-2 divide-y divide-gray-100">@foreach ($uses as $use)
        @php $free = $along['free'][$use->gear_id] ?? null; @endphp
        <li class="py-2"><p class="flex justify-between gap-3"><span class="font-medium">{{ $use->gear->name }}@if ($use->note)<span class="font-normal text-gray-600"> · {{ $use->note }}</span>@endif</span><span class="shrink-0">{{ $use->gear->shown($use->qty) }}</span></p>
            @if ($use->back_at)<p class="text-sm text-gray-600">{{ implode(' · ', array_filter([__('event_gears.use.back', ['came' => Display::number($use->came)]), $use->broken ? __('event_gears.use.broken', ['n' => Display::number($use->broken)]) : null, $use->missing ? __('event_gears.use.missing', ['n' => Display::number($use->missing)]) : null])) }}</p>
            @elseif ($use->out_at)<p class="text-sm text-gray-600">{{ __('event_gears.use.went') }}</p>
            @elseif ($free !== null && $free < $use->qty)<p class="text-sm text-amber-800">{{ __('event_gears.use.over', ['free' => Display::number(max(0, $free)), 'n' => Display::number($use->qty)]) }}@if ($use->short_words) {{ __('event_gears.use.over_words', ['words' => $use->short_words]) }}@endif</p>@endif</li>
    @endforeach</ul>@endif
    @error('gears')<p class="error">{{ $message }}</p>@enderror

    @if ($may)
        @if ($gone->isNotEmpty())
            <form method="POST" action="{{ route('panel.event_gears.uses.came', $booking) }}" class="mt-3 border-t border-gray-100 pt-3" novalidate>@csrf<p class="font-medium">{{ __('event_gears.use.came') }}</p><p class="help">{{ __('event_gears.use.came_help') }}</p>
                @foreach ($gone as $use)<div class="mt-2 grid grid-cols-[2fr_1fr_1fr] items-end gap-2"><span class="pb-2">{{ $use->gear->name }}</span><x-form.number :name="'counts['.$use->id.'][broken]'" :label="$loop->first ? __('event_gears.fields.broken') : null" :decimals="0" aria-label="{{ $use->gear->name }}: {{ __('event_gears.fields.broken') }}" /><x-form.number :name="'counts['.$use->id.'][missing]'" :label="$loop->first ? __('event_gears.fields.missing') : null" :decimals="0" aria-label="{{ $use->gear->name }}: {{ __('event_gears.fields.missing') }}" /></div>@endforeach
                <button type="submit" class="btn-primary mt-3">{{ __('event_gears.use.came_save') }}</button></form>
        @endif
        @if ($along['open'])
            @if ($offer->isEmpty() && $uses->isEmpty())<p class="mt-2"><a href="{{ route('panel.event_gears.create') }}" class="btn-link !px-0">{{ __('event_gears.use.add_first') }}</a></p>
            @elseif ($offer->isNotEmpty())
                <details class="mt-3" @if ($wrong) open @endif><summary class="cursor-pointer text-emerald-800">{{ __($uses->isEmpty() ? 'event_gears.use.write' : 'event_gears.use.change') }}</summary>
                    <form method="POST" action="{{ route('panel.event_gears.uses.plan', $booking) }}" class="mt-2" novalidate>@csrf<p class="help">{{ __('event_gears.use.help') }}</p>
                        @foreach ($offer as $gear)<div class="mt-2 grid grid-cols-[2fr_1fr] items-center gap-2 sm:grid-cols-[2fr_1fr_2fr]"><span>{{ $gear->name }}<span class="block text-xs text-gray-600">{{ __('event_gears.use.free', ['n' => Display::number(max(0, $along['free'][$gear->id] ?? 0))]) }}</span></span>
                            <x-form.number :name="'gears['.$gear->id.'][qty]'" :value="$by->get($gear->id)?->qty" :decimals="0" aria-label="{{ $gear->name }}: {{ __('event_gears.fields.qty') }}" /><div class="col-span-2 sm:col-span-1"><x-form.text :name="'gears['.$gear->id.'][note]'" :value="$by->get($gear->id)?->note" maxlength="200" placeholder="{{ __('event_gears.fields.note') }}" aria-label="{{ $gear->name }}: {{ __('event_gears.fields.note') }}" /></div></div>@endforeach
                        @if ($errors->hasAny(['short', 'short_words']) || old('short'))<div class="mt-2 rounded-lg bg-amber-50 p-3"><x-form.checkbox name="short" :label="__('event_gears.fields.short')" /><div class="mt-2"><x-form.text name="short_words" :label="__('event_gears.fields.short_words')" maxlength="200" /></div></div>@endif
                        <button type="submit" class="btn-primary mt-3">{{ __('event_gears.use.save') }}</button></form></details>
            @endif
        @endif
        <div class="mt-3 flex flex-wrap gap-3">
            @if ($wait->isNotEmpty() && $booking->isStanding())<form method="POST" action="{{ route('panel.event_gears.uses.out', $booking) }}">@csrf<button type="submit" class="btn-secondary">{{ __('event_gears.use.out') }}</button></form>@endif
            @if ($gone->isNotEmpty() || $came->isNotEmpty())<form method="POST" action="{{ route('panel.event_gears.uses.undo', $booking) }}">@csrf<button type="submit" class="btn-link !px-0 text-gray-600">{{ __('event_gears.use.undo') }}</button></form>@endif
        </div>
    @endif
</section>
@endif
