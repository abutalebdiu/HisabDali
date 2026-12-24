{{-- M52.06 Assets and debts by the lines of IT-10B (2023) on the last day of the year. Needs $year, $part, $content, $f, $before. Written by hand (batch 32). --}}
@php
    use App\Modules\HomeTax\Support\TaxForm;
    use App\Modules\HomeTax\Support\TaxPaper;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    use App\Support\TickBox;
    $taka = fn (?int $paisa) => $paisa === null ? '' : Display::number(preg_replace('/\.00$/', '', Money::toTaka($paisa)));
    $lines = [...TaxForm::ASSETS, ...TaxForm::DEBTS];
    $book = [];
    foreach (['assets' => TaxForm::ASSETS, 'debts' => TaxForm::DEBTS] as $side => $keys) {
        foreach ($f[$side] as $key => $l) {
            foreach ($l['items'] as $i) {
                $book[] = $i + ['line' => $key, 'lines' => [...$keys, TaxForm::LEAVE]];
            }
        }
    }
@endphp
<x-layouts.panel :title="__('home_tax.parts.wealth')">
    @include('home_tax::partials.steps')
    <form method="POST" action="{{ route('panel.home_tax.update', [$year, $part]) }}" novalidate>
        @csrf @method('PUT')<input type="hidden" name="form_key" value="{{ old('form_key', \Illuminate\Support\Str::uuid()) }}">
        <section class="card mb-4">
            <h2 class="mb-2 font-semibold">{{ __('home_tax.book_title') }}</h2>
            @if ($book === [])<p class="text-sm text-gray-600">{{ __('home_tax.nothing') }}</p>@endif
            <ul class="divide-y divide-gray-100">
                @foreach ($book as $i)
                    <li class="py-3">
                        <div class="flex justify-between gap-3"><label for="p_{{ $i['key'] }}" class="min-w-0 break-words font-medium">{{ $i['name'] }}</label><span class="shrink-0 tabular-nums">{{ Money::show($i['paisa']) }}</span></div>
                        <select id="p_{{ $i['key'] }}" name="places[{{ $i['key'] }}]" class="input mt-1 text-sm">@foreach ($i['lines'] as $k)<option value="{{ $k }}" @selected(old('places.'.$i['key'], $i['line']) === $k)>{{ TaxPaper::line('wealth', $k) }}</option>@endforeach</select>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="card mb-4">
            <h2 class="font-semibold">{{ __('home_tax.things_title') }}</h2>
            <p class="mb-2 text-sm text-gray-600">{{ __('home_tax.things_help') }}</p>
            @foreach ($content['things'] as $t)
                @php
                    $field = 'things['.$t['id'].']';
                    $dot = 'things.'.$t['id'];
                @endphp
                <fieldset class="mb-3 border-t border-gray-100 pt-3">
                    <legend class="sr-only">{{ $t['name'] }}</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <div><input type="text" name="{{ $field }}[name]" value="{{ old($dot.'.name', $t['name']) }}" maxlength="120" @class(['input', 'input-error' => $errors->has($dot.'.name')]) aria-label="{{ __('home_tax.fields.name') }}">@error($dot.'.name')<p class="error">{{ $message }}</p>@enderror</div>
                        <select name="{{ $field }}[line]" class="input text-sm" aria-label="{{ __('home_tax.fields.line') }}">@foreach ($lines as $k)<option value="{{ $k }}" @selected(old($dot.'.line', $t['line']) === $k)>{{ TaxPaper::line('wealth', $k) }}</option>@endforeach</select>
                        <div><input type="text" inputmode="decimal" autocomplete="off" name="{{ $field }}[taka]" value="{{ old($dot.'.taka', $taka($t['paisa'])) }}" @class(['input', 'input-error' => $errors->has($dot.'.taka')]) aria-label="{{ __('home_tax.fields.taka') }}">@error($dot.'.taka')<p class="error">{{ $message }}</p>@enderror</div>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-4 text-sm">
                        @unless ($t['ok'])<span class="font-medium text-amber-800">{{ __('home_tax.still') }}</span>{{ TickBox::mark($field.'[ok]') }}<label class="flex items-center gap-2"><input type="checkbox" name="{{ $field }}[ok]" value="1" @checked(TickBox::on($field.'[ok]')) class="h-5 w-5 rounded border-gray-300 text-emerald-600">{{ __('home_tax.still_yes') }}</label>@endunless
                        {{ TickBox::mark($field.'[gone]') }}<label class="flex items-center gap-2 text-gray-600"><input type="checkbox" name="{{ $field }}[gone]" value="1" @checked(TickBox::on($field.'[gone]')) class="h-5 w-5 rounded border-gray-300">{{ __('home_tax.gone') }}</label>
                    </div>
                </fieldset>
            @endforeach
            <h3 class="mt-3 text-sm font-semibold text-gray-700">{{ __('home_tax.new_title') }}</h3>
            @for ($n = 0; $n < TaxForm::get('blank_rows'); $n++)
                <div class="mt-2 grid gap-2 border-t border-gray-100 pt-2 sm:grid-cols-3">
                    <div><input type="text" name="new[{{ $n }}][name]" value="{{ old("new.{$n}.name") }}" maxlength="120" class="input" placeholder="{{ __('home_tax.fields.name') }}" aria-label="{{ __('home_tax.fields.name') }}">@error("new.{$n}.name")<p class="error">{{ $message }}</p>@enderror</div>
                    <div><select name="new[{{ $n }}][line]" class="input text-sm" aria-label="{{ __('home_tax.fields.line') }}"><option value="">{{ __('home_tax.choose') }}</option>@foreach ($lines as $k)<option value="{{ $k }}" @selected(old("new.{$n}.line") === $k)>{{ TaxPaper::line('wealth', $k) }}</option>@endforeach</select>@error("new.{$n}.line")<p class="error">{{ $message }}</p>@enderror</div>
                    <div><input type="text" inputmode="decimal" autocomplete="off" name="new[{{ $n }}][taka]" value="{{ old("new.{$n}.taka") }}" class="input" placeholder="{{ __('home_tax.fields.taka') }}" aria-label="{{ __('home_tax.fields.taka') }}">@error("new.{$n}.taka")<p class="error">{{ $message }}</p>@enderror</div>
                </div>
            @endfor
        </section>

        <section class="card mb-4">
            <label for="last_wealth" class="label">{{ __('home_tax.fields.last_wealth') }}</label>
            <input type="text" inputmode="decimal" autocomplete="off" id="last_wealth" name="last_wealth" value="{{ old('last_wealth', $taka($content['last_wealth'])) }}" @class(['input max-w-xs', 'input-error' => $errors->has('last_wealth')])>
            @error('last_wealth')<p class="error">{{ $message }}</p>@enderror
            <p class="help">{{ __('home_tax.last_help') }}@if ($before !== null) {{ __('home_tax.last_now', ['amount' => Money::signed($before)]) }}@endif</p>
            <label for="words" class="label mt-3">{{ __('home_tax.fields.note') }}</label>
            <textarea id="words" name="words" rows="2" maxlength="1000" class="input">{{ old('words', $content['words']) }}</textarea>
            @error('words')<p class="error">{{ $message }}</p>@enderror
            <p class="help">{{ __('home_tax.no_numbers') }}</p>
        </section>
        <div class="sticky bottom-0 mb-4 border-t border-gray-200 bg-white/95 py-3"><button type="submit" class="btn-primary">{{ __('home_tax.save') }}</button></div>
    </form>
    <section class="card mb-4"><h2 class="mb-1 font-semibold">{{ __('home_tax.check_title') }}</h2>@include('home_tax::partials.check')</section>
</x-layouts.panel>
