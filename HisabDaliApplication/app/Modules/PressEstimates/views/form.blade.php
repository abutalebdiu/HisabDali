{{--
    M46.02 The page of an estimate: the questions of its kind, "work it out",
    and under them the figures, each of which can be written over. Works
    without javascript. Needs $estimate (null = new), $start, $kind, $key,
    $look (Estimator's result), $cost (may see costs), $papers, $machines,
    $finishes, $customers. Added by hand (batch 28).
--}}
@php
    use App\Modules\PressRates\Support\PressSettings; use App\Support\Access\Access; use App\Support\Display;
    $new = $estimate === null; $title = $new ? __('press_estimates.new') : __('press_estimates.edit_title', ['n' => $estimate->number()]);
    $f = fn (string $k) => __('press_estimates.fields.'.$k); $h = fn (string $k) => __('press_estimates.help.'.$k); $v = fn (string $k) => data_get($start, $k);
    $cover = $kind === 'book';
    $rows = fn (string $k, int $most) => min($most, max(2, 1 + count((array) old($k, data_get($start, $k, [])))));
    $box = 'input !w-28';
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $new ? route('panel.press_estimates.index') : route('panel.press_estimates.show', $estimate) }}" class="btn-link !px-0">← {{ $new ? __('press_estimates.title') : $estimate->number() }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $title }}: {{ __('press_estimates.kinds.'.$kind) }}</h1>
    @if ($new)<p class="mb-3 text-sm"><a href="{{ route('panel.press_estimates.create') }}" class="btn-link !px-0">{{ __('press_estimates.change_kind') }}</a></p>@endif
    @if ($like)<p class="mb-3 text-sm text-gray-700">{{ __('press_estimates.copied', ['n' => $like->number()]) }}</p>@endif
    @if ($papers === [] || $machines === [])
        <p class="card text-amber-900">{{ __(Access::allows('service.press.rate.manage') ? 'press_estimates.no_lists' : 'press_estimates.no_lists_ask') }} @allowed('service.press.rate.manage')<a href="{{ route('panel.press_rates.index') }}" class="underline">{{ __('press_rates.title') }}</a>@endallowed</p>
    @else
    <form method="POST" action="{{ $new ? route('panel.press_estimates.store') : route('panel.press_estimates.update', $estimate) }}" class="max-w-4xl space-y-4" novalidate>
        @csrf @unless ($new) @method('PUT') @endunless
        <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="kind" value="{{ $kind }}">
        <button type="submit" name="look" value="1" hidden tabindex="-1" aria-hidden="true"></button>
        <section class="card space-y-4"><h2 class="font-semibold">{{ __('press_estimates.sections.what') }}</h2>
            <x-form.text name="name" :label="$f('name')" :value="$v('name')" required maxlength="120" :help="$h('name')" />
            <div>
                <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ $f('preset') }}">
                    @foreach ((array) PressSettings::get('presets') as $one => $size)<label class="cursor-pointer rounded-full border border-gray-300 bg-white px-3 py-1.5 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="preset" value="{{ $one }}" class="sr-only" data-w="{{ $size['width'] }}" data-h="{{ $size['height'] }}" data-u="{{ $size['unit'] }}" @checked(old('preset') === $one)>{{ __('press_estimates.presets.'.$one) }}</label>@endforeach
                </div>
                <div class="mt-3 grid grid-cols-3 gap-3">
                    <x-form.number name="width" :decimals="3" :label="$f('width')" :value="$v('width')" />
                    <x-form.number name="height" :decimals="3" :label="$f('height')" :value="$v('height')" />
                    <x-form.select name="unit" :label="$f('unit')" :value="$v('unit')" :options="__('press_rates.units')" required />
                </div><p class="help">{{ $h($kind === 'packet' ? 'size_packet' : 'size') }}</p>
            </div>
            @if ($kind === 'book')
                <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="pages" :decimals="0" :label="$f('pages')" :value="$v('pages')" required /><x-form.checkbox name="has_cover" :label="$f('has_cover')" :checked="(bool) $v('has_cover')" /></div>
            @elseif ($kind === 'memo')
                <div class="grid grid-cols-2 gap-3"><x-form.number name="leaves" :decimals="0" :label="$f('leaves')" :value="$v('leaves')" required /><x-form.number name="copies" :decimals="0" :label="$f('copies')" :value="$v('copies')" :help="$h('copies')" /></div>
            @endif
            <div><div class="grid grid-cols-3 gap-3">@for ($i = 0; $i < (int) PressSettings::get('quantities'); $i++)<x-form.number :name="'quantities['.$i.']'" :decimals="0" :label="$f('quantity').($i ? ' ('.Display::number($i + 1).')' : '')" :value="$v('quantities.'.$i)" />@endfor</div><p class="help">{{ $h('quantities') }}</p></div>
        </section>

        <section class="card space-y-4"><h2 class="font-semibold">{{ __('press_estimates.sections.paper') }}</h2>
            @foreach ($cover ? ['main', 'cover'] : ['main'] as $part)
                <fieldset @class(['border-t border-gray-100 pt-3' => $part === 'cover']) @if ($part === 'cover') data-cover @endif>@if ($cover)<legend class="float-left mb-1 w-full font-medium">{{ __('press_estimates.parts.'.$part) }}</legend>@endif
                    <div class="clear-both grid gap-3 sm:grid-cols-2">
                        <x-form.select :name="'parts['.$part.'][paper_id]'" :label="$f('paper')" :value="$v('parts.'.$part.'.paper_id')" :options="$papers" />
                        <x-form.select :name="'parts['.$part.'][machine_id]'" :label="$f('machine')" :value="$v('parts.'.$part.'.machine_id')" :options="$machines" />
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        <x-form.number :name="'parts['.$part.'][front]'" :decimals="0" :label="$f('front')" :value="$v('parts.'.$part.'.front')" />
                        <x-form.number :name="'parts['.$part.'][back]'" :decimals="0" :label="$f('back')" :value="$v('parts.'.$part.'.back')" :help="$h('colours')" />
                    </div>
                    <x-form.checkbox :name="'parts['.$part.'][own_paper]'" :label="$f('own_paper')" :checked="(bool) $v('parts.'.$part.'.own_paper')" />
                    @if ($part === 'cover')<div class="mt-3 max-w-xs"><x-form.number name="spine" :decimals="3" :label="$f('spine')" :value="$v('spine')" :help="$h('spine')" /></div>@endif
                </fieldset>
            @endforeach
        </section>

        <section class="card space-y-4"><h2 class="font-semibold">{{ __('press_estimates.sections.more') }}</h2>
            @if ($finishes !== [])
                <div>@for ($i = 0; $i < $rows('finishes', (int) PressSettings::get('finish_rows')); $i++)
                    <div class="mb-2 grid grid-cols-[1fr_7rem] gap-3"><x-form.select :name="'finishes['.$i.'][id]'" :label="$i ? null : $f('finish')" :aria-label="$f('finish')" :value="$v('finishes.'.$i.'.id')" :options="$finishes" /><x-form.number :name="'finishes['.$i.'][times]'" :decimals="0" :label="$i ? null : $f('times')" :aria-label="$f('times')" :value="$v('finishes.'.$i.'.times')" /></div>
                @endfor<p class="help">{{ $h('times') }}</p></div>
            @endif
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <x-form.number name="hours" :label="$f('hours')" :value="$v('hours')" /><x-form.number name="design" :label="$f('design')" :value="$v('design')" /><x-form.number name="carriage" :label="$f('carriage')" :value="$v('carriage')" /><x-form.number name="gap" :decimals="3" :label="$f('gap')" :value="$v('gap')" />
            </div>
            <div>@for ($i = 0; $i < $rows('own', (int) PressSettings::get('own_rows')); $i++)
                <div class="mb-2 grid grid-cols-[1fr_7rem] gap-3"><x-form.text :name="'own['.$i.'][name]'" :label="$i ? null : $f('own_name')" :aria-label="$f('own_name')" :value="$v('own.'.$i.'.name')" maxlength="80" /><x-form.number :name="'own['.$i.'][amount]'" :label="$i ? null : $f('own_amount')" :aria-label="$f('own_amount')" :value="$v('own.'.$i.'.amount')" /></div>
            @endfor</div>
            @if ($cost)<div class="max-w-xs"><x-form.number name="profit" :label="$f('profit')" :value="$v('profit')" :help="$h('profit')" /></div>@endif
        </section>

        <details class="card" @if (old('customer_name') || old('party_id') || $v('party_id') || $v('customer_name') || $errors->hasAny(['party_id', 'customer_name', 'mobile'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('press_estimates.sections.who') }}</summary><p class="help">{{ $h('customer') }}</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                @if ($customers !== [])<div class="sm:col-span-2"><x-form.select name="party_id" :label="$f('party_id')" :value="$v('party_id')" :options="$customers" /></div>@endif
                <x-form.text name="customer_name" :label="$f('customer_name')" :value="$v('customer_name')" maxlength="100" /><x-form.mobile name="mobile" :label="$f('mobile')" :value="$v('mobile')" />
                <div class="sm:col-span-2"><x-form.textarea name="notes" rows="2" :label="$f('notes')" :value="$v('notes')" maxlength="1000" /></div>
            </div>
        </details>

        <div id="result" class="space-y-4">
            @if ($letGo)<p class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="status">{{ $letGo }}</p>@endif
            @if ($look)<input type="hidden" name="typed_for" value="{{ $look['shape'] ?? '' }}">@foreach ($look['options'] as $i => $option)<input type="hidden" name="typed_qty[{{ $i }}]" value="{{ $option['qty'] }}">@endforeach
            {{-- After a slip in a box above there are no figures on the page: what was written over them is kept. --}}
            @else<input type="hidden" name="typed_for" value="{{ old('typed_for') }}">@foreach (\Illuminate\Support\Arr::dot(['typed' => (array) old('typed', []), 'typed_qty' => (array) old('typed_qty', [])]) as $dot => $text)@if (is_scalar($text) && $text !== '')<input type="hidden" name="{{ preg_replace('/\.([^.]+)/', '[$1]', $dot) }}" value="{{ $text }}">@endif @endforeach @endif
            @if ($look)@include('press_estimates::partials.figures', ['result' => $look, 'edit' => true])@endif
            <div class="flex flex-wrap items-center gap-2">
                <button type="submit" name="look" value="1" @class(['!py-3 text-base', 'btn-primary' => ! $look, 'btn-secondary' => $look])>{{ __($look ? 'press_estimates.look_again' : 'press_estimates.look') }}</button>
                <button type="submit" @class(['!py-3 text-base', 'btn-primary' => $look, 'btn-secondary' => ! $look])>{{ __('press_estimates.save') }}</button>
            </div>
            <p class="help">{{ $h('today') }}</p>
        </div>
    </form>
    <script>
        // A known size fills the boxes, and boxes written by hand let go of it; the cover shows only while there is one. Without javascript the server does the first, and all boxes show.
        (function () {
            const at = (id) => document.getElementById(id), boxes = [at('width'), at('height'), at('unit')], picks = document.querySelectorAll('input[name="preset"]');
            picks.forEach((p) => p.addEventListener('change', () => { boxes[0].value = p.dataset.w; boxes[1].value = p.dataset.h; boxes[2].value = p.dataset.u; }));
            boxes.forEach((b) => b.addEventListener('input', () => picks.forEach((p) => { p.checked = false; })));
            const tick = at('has_cover'), cover = document.querySelector('[data-cover]');
            if (tick && cover) { const show = () => { cover.hidden = ! tick.checked; }; tick.addEventListener('change', show); show(); }
        })();
    </script>
    @endif
</x-layouts.panel>
