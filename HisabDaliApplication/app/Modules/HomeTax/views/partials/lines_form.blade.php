{{-- M52.06 Form of income or costs: a line for each heading, and an own sum for each line. Needs $f, $part, $year, $content, $lines (keys of the form that take a sum). Added by hand (batch 32). --}}
@php
    use App\Modules\HomeTax\Support\TaxPaper;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $taka = fn (?int $paisa) => $paisa === null ? '' : Display::number(preg_replace('/\.00$/', '', Money::toTaka($paisa)));
    $all = $f[$part];
@endphp
<form method="POST" action="{{ route('panel.home_tax.update', [$year, $part]) }}" novalidate>
    @csrf @method('PUT')
    <section class="card mb-4">
        <h2 class="mb-2 font-semibold">{{ __('home_tax.heads_title') }}</h2>
        @if (array_sum(array_map(fn ($l) => count($l['heads']), $all)) === 0)<p class="text-sm text-gray-600">{{ __('home_tax.none_heads') }}</p>@endif
        <ul class="divide-y divide-gray-100">
            @foreach ($all as $key => $l)
                @foreach ($l['heads'] as $h)
                    <li class="py-3">
                        <div class="flex justify-between gap-3"><label for="h_{{ $h['id'] }}" class="min-w-0 break-words font-medium">{{ $h['name'] }}</label><span class="shrink-0 tabular-nums">{{ Money::signed($h['paisa']) }}</span></div>
                        <select id="h_{{ $h['id'] }}" name="heads[{{ $h['id'] }}]" class="input mt-1 text-sm">
                            @foreach (array_keys($all) as $k)<option value="{{ $k }}" @selected((string) old('heads.'.$h['id'], $key) === (string) $k)>{{ TaxPaper::line($part, $k) }}</option>@endforeach
                        </select>
                    </li>
                @endforeach
            @endforeach
        </ul>
    </section>
    <section class="card mb-4">
        <h2 class="font-semibold">{{ __('home_tax.lines_title') }}</h2>
        <p class="mb-2 text-sm text-gray-600">{{ __('home_tax.lines_help') }}</p>
        <ul class="divide-y divide-gray-100">
            @foreach ($lines as $key)
                @php
                    $l = $all[$key];
                    $dot = 'lines.'.$key;
                    $open = $l['typed'] !== null || filled($l['words']) || $errors->has($dot.'.taka') || $errors->has($dot.'.words');
                @endphp
                <li class="py-3">
                    <details @if ($open) open @endif>
                        <summary class="flex cursor-pointer justify-between gap-3"><span class="min-w-0 break-words">{{ TaxPaper::line($part, $key) }}</span><span class="shrink-0 font-semibold tabular-nums">{{ Money::signed($l['counted']) }}</span></summary>
                        <p class="mt-1 text-xs text-gray-600">{{ __('home_tax.in_book', ['amount' => Money::signed($l['book'])]) }}</p>
                        <div class="mt-1 grid gap-2 sm:grid-cols-3">
                            <div><label class="text-xs text-gray-600" for="l_{{ $key }}">{{ __('home_tax.yours') }}</label><input type="text" inputmode="decimal" autocomplete="off" id="l_{{ $key }}" name="lines[{{ $key }}][taka]" value="{{ old($dot.'.taka', $taka($l['typed'])) }}" @class(['input', 'input-error' => $errors->has($dot.'.taka')])>@error($dot.'.taka')<p class="error">{{ $message }}</p>@enderror</div>
                            <div class="sm:col-span-2"><label class="text-xs text-gray-600" for="w_{{ $key }}">{{ __('home_tax.yours_words') }}</label><input type="text" id="w_{{ $key }}" name="lines[{{ $key }}][words]" value="{{ old($dot.'.words', $l['words']) }}" maxlength="200" @class(['input', 'input-error' => $errors->has($dot.'.words')])>@error($dot.'.words')<p class="error">{{ $message }}</p>@enderror</div>
                        </div>
                    </details>
                </li>
            @endforeach
        </ul>
        <p class="mt-2 flex justify-between gap-3 border-t border-gray-200 pt-2 font-semibold"><span>{{ __($part === 'income' ? 'home_tax.total_income' : 'home_tax.total') }}</span><span class="tabular-nums">{{ Money::signed($f[$part.'_total']) }}</span></p>
    </section>
    <div class="sticky bottom-0 mb-4 border-t border-gray-200 bg-white/95 py-3"><button type="submit" class="btn-primary">{{ __('home_tax.save') }}</button></div>
</form>
