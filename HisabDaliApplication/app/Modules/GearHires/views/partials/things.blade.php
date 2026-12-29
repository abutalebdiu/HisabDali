{{-- M68.05 The things of a hire on the form: number, rent by the day or once, price. Another price than that of the list only for who may ($own). Needs $gears, $free, $hire (null = new), $own. Added by hand (batch 41). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; $taka = fn (?int $p) => $p === null ? null : rtrim(rtrim(Money::toTaka($p), '0'), '.'); $of = $hire?->lines->keyBy('gear_id') ?? collect();
@endphp
@error('lines')<p class="error">{{ $message }}</p>@enderror
<ul class="divide-y divide-gray-100">@foreach ($gears as $gear)
    @php
        $line = $of->get($gear->id); $by = $line?->rent_by ?? ($gear->day_paisa === null && $gear->event_paisa !== null ? 'hire' : 'day'); $n = $free[$gear->id] ?? null; $f = 'lines['.$gear->id.']';
        $prices = implode(', ', array_filter([$gear->day_paisa === null ? null : __('event_gears.list.by_day', ['sum' => Money::show($gear->day_paisa)]), $gear->event_paisa === null ? null : __('event_gears.list.by_event', ['sum' => Money::show($gear->event_paisa)])]));
    @endphp
    <li class="py-3"><p class="flex justify-between gap-3"><span class="font-medium">{{ $gear->name }}</span>@if ($n !== null)<span @class(['shrink-0 text-sm', 'text-gray-600' => $n > 0, 'text-rose-700' => $n <= 0])>{{ __('gear_hires.form.free', ['n' => Display::number(max(0, $n))]) }}</span>@endif</p>
        @if ($prices !== '')<p class="text-sm text-gray-600">{{ $prices }}</p>@endif
        <div class="mt-1 grid grid-cols-3 gap-2"><x-form.number :name="$f.'[qty]'" :value="$line?->qty" :decimals="0" placeholder="{{ __('gear_hires.fields.qty') }}" aria-label="{{ $gear->name }}: {{ __('gear_hires.fields.qty') }}" />
            <x-form.select :name="$f.'[rent_by]'" :options="__('gear_hires.rent_by')" :value="$by" aria-label="{{ $gear->name }}: {{ __('gear_hires.fields.rent_by') }}" />
            @if ($own || $gear->day_paisa === null || $gear->event_paisa === null)<x-form.number :name="$f.'[rate]'" :value="$line !== null && $line->rate_paisa !== $line->list_paisa ? $taka($line->rate_paisa) : null" placeholder="{{ $prices === '' ? __('gear_hires.fields.rate') : __('gear_hires.form.other_rate') }}" aria-label="{{ $gear->name }}: {{ __('gear_hires.fields.rate') }}" />@endif</div>
        @unless ($own || $gear->day_paisa === null || $gear->event_paisa === null) @error('lines.'.$gear->id.'.rate')<p class="error">{{ $message }}</p>@enderror @endunless</li>
@endforeach</ul>
<p class="help">{{ __('gear_hires.form.rate_help') }}</p>
@if ($errors->hasAny(['short', 'short_words']) || old('short'))<div class="mt-2 rounded-lg bg-amber-50 p-3"><x-form.checkbox name="short" :label="__('gear_hires.fields.short')" /><div class="mt-2"><x-form.text name="short_words" :label="__('gear_hires.fields.short_words')" maxlength="200" /></div></div>@endif
