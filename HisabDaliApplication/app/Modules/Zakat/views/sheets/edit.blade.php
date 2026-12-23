{{--
    M13.19 A sheet of zakat while it is worked on (/panel/zakat/{sheet}): one form for the day, the rules, the prices, the weights and every line.
    Works without a script; every press keeps what was typed. Added by hand (batch 26).
    Needs $sheet, $content, $result, $payments, $given, $whose, $near, $last, $sources, $formKey, $mayExport.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Zakat\Support\Paper;
    use App\Modules\Zakat\Support\Weights;
    use App\Modules\Zakat\Support\ZakatSettings;
    use App\Support\Display;
    use Illuminate\Support\Carbon;

    $personal = $sheet->isPersonal();
    $choices = $content['choices'];
    $needed = $choices['nisab'];
    $taka = fn (?int $paisa) => $paisa ? Display::number(preg_replace('/\.00$/', '', Money::toTaka($paisa))) : '';
    $groups = ['asset' => Paper::groups($content, 'asset'), 'debt' => Paper::groups($content, 'debt')];
@endphp
<x-layouts.panel :title="__('zakat.title')">
    <a href="{{ route('panel.zakat.index') }}" class="btn-link !px-0 text-sm">← {{ __('zakat.back') }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ $personal ? __('zakat.kinds.personal') : __('zakat.kinds.business', ['name' => $whose]) }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('zakat.day', ['day' => Display::date($sheet->on_day)]) }} · {{ __('zakat.states.draft') }}@if ($sheet->version_no > 1) · {{ __('zakat.version', ['no' => Display::number($sheet->version_no)]) }}@endif</p>

    @include('zakat::partials.method', ['checked' => ZakatSettings::checked()])
    @if ($near)<p class="card mb-3 !py-2 text-sm text-amber-800">{{ __('zakat.near', ['day' => Display::date($near->on_day)]) }} <a href="{{ route('panel.zakat.show', $near) }}" class="underline">{{ __('zakat.open') }}</a></p>@endif

    <form method="POST" action="{{ route('panel.zakat.update', $sheet) }}" novalidate>
        @csrf @method('PUT')
        {{-- Enter in a box saves; without this another button of the page could be pressed. --}}
        <button type="submit" name="do" value="save" class="sr-only" tabindex="-1" aria-hidden="true">{{ __('zakat.save') }}</button>
        @if ($errors->any())<p class="card mb-3 !border-rose-300 bg-rose-50 text-sm text-rose-800" role="alert">{{ $errors->first() }}</p>@endif

        <section class="card mb-4" aria-labelledby="prices-title">
            <h2 id="prices-title" class="font-semibold">{{ __('zakat.prices_title') }}</h2>
            <p class="mb-3 text-sm text-gray-600">{{ __('zakat.prices_help') }}</p>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (['silver', 'gold'] as $metal)
                    <div>
                        <label for="price_{{ $metal }}" class="label">{{ __('zakat.price_of.'.$metal) }}</label>
                        <input type="text" inputmode="decimal" autocomplete="off" id="price_{{ $metal }}" name="prices[{{ $metal }}][taka]" value="{{ old('prices.'.$metal.'.taka', $taka($content['prices'][$metal]['paisa'] ?? null)) }}" @class(['input', 'input-error' => $errors->has('prices.'.$metal) || $errors->has('prices.'.$metal.'.taka')])>
                        @if ($needed === $metal && empty($content['prices'][$metal]))<p class="help">{{ __('zakat.needed') }}</p>@endif
                        @if (($last[$metal] ?? null) && empty($content['prices'][$metal]))<p class="help">{{ __('zakat.last_price', ['price' => Money::show($last[$metal]['paisa']), 'day' => Display::date(Carbon::parse($last[$metal]['day']))]) }}</p>@endif
                        @foreach (['prices.'.$metal, 'prices.'.$metal.'.taka'] as $key)@error($key)<p class="error">{{ $message }}</p>@enderror @endforeach
                        @if ($metal === 'gold' && $personal)
                            <label for="price_carat" class="label mt-2">{{ __('zakat.price_carat') }}</label>
                            <input type="text" inputmode="numeric" autocomplete="off" id="price_carat" name="prices[gold][carat]" value="{{ old('prices.gold.carat', Display::number($content['prices']['gold']['carat'] ?? null)) }}" @class(['input', 'input-error' => $errors->has('prices.gold.carat')])>
                            @error('prices.gold.carat')<p class="error">{{ $message }}</p>@enderror
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        <details class="card mb-4" @if ($errors->hasAny(['on_day', 'choices.*'])) open @endif>
            <summary class="cursor-pointer font-semibold">{{ __('zakat.choices_title') }}</summary>
            <ul class="mt-1 text-sm text-gray-600">@foreach (Paper::choices($content, $personal) as $label => $chosen)<li>{{ $label }}: <span class="font-medium text-gray-800">{{ $chosen }}</span></li>@endforeach</ul>
            <p class="mt-2 text-sm text-gray-600">{{ __('zakat.choices_help') }}</p>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <x-form.date name="on_day" :label="__('zakat.fields.on_day')" :value="$sheet->on_day->toDateString()" required />
                @foreach (ZakatSettings::CHOICES as $key => $allowed)
                    @continue($key === 'stock' && $personal)
                    <div>
                        <label for="choice_{{ $key }}" class="label">{{ __("zakat.choices.{$key}.label") }}</label>
                        <select id="choice_{{ $key }}" name="choices[{{ $key }}]" class="input">@foreach ($allowed as $value)<option value="{{ $value }}" @selected(old('choices.'.$key, $choices[$key]) === $value)>{{ __("zakat.choices.{$key}.options.{$value}") }}</option>@endforeach</select>
                        <p class="help">{{ __("zakat.choices.{$key}.help") }}</p>
                    </div>
                @endforeach
            </div>
        </details>

        @if ($personal)
            <section class="card mb-4" aria-labelledby="metal-title">
                <h2 id="metal-title" class="font-semibold">{{ __('zakat.metal_title') }}</h2>
                <p class="mb-3 text-sm text-gray-600">{{ __('zakat.metal_help') }}</p>
                @foreach (['gold' => ZakatSettings::get('gold_rows'), 'silver' => 1] as $metal => $rows)
                    @for ($i = 0; $i < $rows; $i++)
                        @php($was = $content['metals'][$metal][$i] ?? [])
                        <fieldset class="mb-3 border-t border-gray-100 pt-2">
                            <legend class="text-sm font-medium">{{ __('zakat.lines.'.$metal) }}@if ($rows > 1) {{ Display::number($i + 1) }}@endif</legend>
                            <div class="grid grid-cols-3 gap-2 sm:grid-cols-5">
                                @foreach ([...array_keys(Weights::UNITS), ...($metal === 'gold' ? ['carat'] : [])] as $unit)
                                    @php($key = "metals.{$metal}.{$i}.{$unit}")
                                    <div>
                                        <label for="m_{{ $metal }}_{{ $i }}_{{ $unit }}" class="text-xs text-gray-600">{{ $unit === 'carat' ? __('zakat.fields.carat') : __('zakat.units.'.$unit) }}</label>
                                        <input type="text" inputmode="decimal" autocomplete="off" id="m_{{ $metal }}_{{ $i }}_{{ $unit }}" name="metals[{{ $metal }}][{{ $i }}][{{ $unit }}]" value="{{ old($key, Display::number($was[$unit] ?? null)) }}" @class(['input', 'input-error' => $errors->has($key)])>
                                        @error($key)<p class="error">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endfor
                @endforeach
            </section>
        @endif

        <p class="mb-2 text-sm text-gray-600">{{ __('zakat.lines_help') }}</p>
        @foreach (['asset' => 'assets_title', 'debt' => 'debts_title'] as $side => $title)
            @if ($groups[$side] !== [])
                <h2 class="mb-2 mt-4 text-lg font-semibold">{{ __('zakat.'.$title) }}</h2>
                @foreach ($groups[$side] as $group => $lines)
                    <section class="card mb-3">
                        <h3 class="text-sm font-semibold text-gray-700">{{ __('zakat.groups.'.$group) }}</h3>
                        <ul class="divide-y divide-gray-100">@foreach ($lines as $l)@include('zakat::partials.line', ['l' => $l, 'personal' => $personal])@endforeach</ul>
                    </section>
                @endforeach
            @endif
        @endforeach
        @if ($personal && ! isset($groups['asset']['business']))<p class="mb-3 text-sm text-gray-600">{{ __('zakat.no_business_sheet') }}</p>@endif

        <section class="card mb-4" aria-labelledby="more-title">
            <h2 id="more-title" class="font-semibold">{{ __('zakat.more') }}</h2>
            <p class="mb-2 text-sm text-gray-600">{{ __('zakat.more_help') }}</p>
            @for ($i = 0; $i < ZakatSettings::get('blank_lines'); $i++)
                <div class="mb-3 grid gap-2 sm:grid-cols-3">
                    <select name="new[{{ $i }}][side]" class="input" aria-label="{{ __('zakat.more') }}">@foreach (__('zakat.sides') as $side => $label)<option value="{{ $side }}" @selected(old("new.{$i}.side", $i === 1 ? 'debt' : 'asset') === $side)>{{ $label }}</option>@endforeach</select>
                    <div><input type="text" name="new[{{ $i }}][name]" value="{{ old("new.{$i}.name") }}" maxlength="100" class="input" placeholder="{{ __('zakat.fields.name') }}" aria-label="{{ __('zakat.fields.name') }}">@error("new.{$i}.name")<p class="error">{{ $message }}</p>@enderror</div>
                    <div><input type="text" inputmode="decimal" autocomplete="off" name="new[{{ $i }}][taka]" value="{{ old("new.{$i}.taka") }}" class="input" placeholder="{{ __('zakat.fields.taka') }}" aria-label="{{ __('zakat.fields.taka') }}">@error("new.{$i}.taka")<p class="error">{{ $message }}</p>@enderror</div>
                </div>
            @endfor
            @error('new')<p class="error">{{ $message }}</p>@enderror
        </section>

        <div class="sticky bottom-0 mb-4 flex flex-wrap gap-2 border-t border-gray-200 bg-white/95 py-3">
            <button type="submit" name="do" value="save" class="btn-primary">{{ __('zakat.save') }}</button>
            <button type="submit" name="do" value="finish" class="btn-secondary">{{ __('zakat.finish') }}</button>
        </div>
        <p class="help mb-4">{{ __('zakat.finish_help') }}</p>
    </form>

    @include('zakat::partials.result')
    @include('zakat::partials.giving')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <a href="{{ route('panel.zakat.show', [$sheet, 'print' => 1]) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('zakat.print') }}</a>
        <form method="POST" action="{{ route('panel.zakat.destroy', $sheet) }}">@csrf @method('DELETE')<button type="submit" class="btn-link text-red-700">{{ __('zakat.discard') }}</button></form>
    </div>
    <p class="help">{{ __('zakat.discard_help') }}</p>
</x-layouts.panel>
