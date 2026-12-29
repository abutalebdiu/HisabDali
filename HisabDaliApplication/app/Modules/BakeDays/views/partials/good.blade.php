{{-- M67.02 One good at the end of the day. Needs $good, $f (DayFigures), $past (to throw away), $mayWrite. Added by hand (batch 40). --}}
@php
    use App\Modules\BakeDays\Models\BakeDayLine; use App\Modules\Stock\Support\Num; use App\Support\Display; $q = fn (int $milli) => ($milli < 0 ? '−' : '').Display::quantity(Num::format(abs($milli), 3));
    $id = (string) $good->item_id; $unit = $good->item->unitSymbol(); $name = 'rows['.$id.']'; $old = fn (string $k, ?string $v) => is_string($o = old('rows.'.$id.'.'.$k, $v)) ? $o : null; $way = $old('way', $past > 0 ? BakeDayLine::WASTE : null); $reason = $old('reason', $past > 0 ? 'stale' : null);
@endphp
<section class="card space-y-3 !p-4" aria-label="{{ $good->item->name }}">
    <h2 class="flex items-baseline justify-between gap-3"><span class="font-semibold">{{ $good->item->name }}</span><span class="shrink-0 text-sm">{{ __('bake_days.lines.should') }} <strong @class(['text-lg', 'text-red-700' => $f['end'] < 0])>{{ $q($f['end']) }}</strong> {{ $unit }}</span></h2>
    <dl class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-600">
        @foreach (['start', 'made', 'sold', 'out', 'in', 'waste', 'other'] as $k)@if ($f[$k] !== 0 || in_array($k, ['made', 'sold'], true))<div class="flex gap-1"><dt>{{ __('bake_days.lines.'.$k) }}</dt><dd class="font-medium text-gray-900">{{ $q($f[$k]) }}@if ($k === 'sold' && $f['sale_back'] !== 0) <span class="font-normal text-gray-600">({{ __('bake_days.lines.sale_back', ['qty' => $q($f['sale_back'])]) }})</span>@endif</dd></div>@endif @endforeach
    </dl>
    @if ($mayWrite)
        <input type="hidden" name="{{ $name }}[seen]" value="{{ $f['end'] }}">
        <div class="flex flex-wrap items-start gap-4"><div class="w-32"><x-form.number :name="$name.'[left]'" :label="__('bake_days.fields.left')" :decimals="3" :value="$past > 0 ? $q($f['end'] - $past) : null" class="text-right text-lg" /></div>
            <fieldset class="min-w-0 flex-1 text-sm"><legend class="label">{{ __('bake_days.fields.way') }}</legend><div class="flex flex-wrap gap-2">
                @foreach ([BakeDayLine::WASTE, BakeDayLine::COUNT] as $w)<label class="flex min-h-11 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="{{ $name }}[way]" value="{{ $w }}" class="h-5 w-5" @checked($way === $w)> {{ __('bake_days.ways.'.$w) }}</label>@endforeach</div>
                @error('rows.'.$id.'.way')<p class="error">{{ $message }}</p>@enderror
                <div class="mt-2 flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('bake_days.fields.reason') }}">@foreach (BakeDayLine::REASONS as $r)<label class="flex min-h-9 items-center gap-1.5 rounded-full border border-gray-200 px-3 py-1"><input type="radio" name="{{ $name }}[reason]" value="{{ $r }}" @checked($reason === $r)> {{ __('bake_days.reasons.'.$r) }}</label>@endforeach</div>
                @error('rows.'.$id.'.reason')<p class="error">{{ $message }}</p>@enderror
            </fieldset></div>
    @endif
</section>
