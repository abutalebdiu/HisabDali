{{--
    M81.07 The form of a quote. Every button is a plain button of this one form, so it works without javascript: what was typed comes back
    (Requests\QuoteRequest::draft). Needs $booking and $job (Support\JobPage::provider). Added by hand (batch 23).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceJobs\Support\JobPage; use App\Support\Display;
    $picks = JobPage::picks($booking, old('find')); $visit = $booking->price_type === 'visit_quote'; $typed = old('lines');
    $lines = is_array($typed) && $typed !== [] ? array_values($typed) : [['kind' => 'labour'], ['kind' => 'labour'], ['kind' => 'part'], ['kind' => 'part']];
    $f = fn (string $key, array $fill = []) => __('service_job.form.'.$key, $fill); $wrong = collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'lines') || in_array($k, ['quote_note', 'form_key', 'quote'], true));
@endphp
<details class="card" id="quote" @if ($typed !== null || $wrong || ($visit && $job['quotes']->isEmpty())) open @endif>
    <summary class="cursor-pointer font-semibold">{{ $f(! $visit ? 'title_extra' : ($job['quotes']->isEmpty() ? 'title' : 'title_more')) }}</summary>
    <p class="mt-2 text-sm text-gray-600">{{ $f('intro') }}</p>
    @if (! $visit)<p class="mt-1 text-sm text-gray-600">{{ $f('extra') }}</p>@elseif ((int) $booking->visit_paisa > 0)<p class="mt-1 text-sm text-gray-600">{{ $f($booking->term('visit_in_quote') ? 'visit_off' : 'visit_apart', ['amount' => Money::show((int) $booking->visit_paisa)]) }}</p>@endif
    <form method="POST" action="{{ route('panel.service_work.quote', $booking->number) }}" class="mt-3 space-y-4" novalidate>
        @csrf
        {{-- Enter in a field presses the first button of a form: this one changes nothing. --}}
        <button type="submit" name="do" value="keep" class="sr-only" tabindex="-1" aria-hidden="true">{{ $f('more') }}</button>
        <input type="hidden" name="form_key" value="{{ old('form_key', (string) Illuminate\Support\Str::uuid()) }}">

        <div>
            <h3 class="text-sm font-medium">{{ $f('mine') }}</h3>
            @if ($picks['rates']->isEmpty())
                <p class="text-sm text-gray-600">{{ $f('mine_none') }} @allowed('commerce.service.profile.manage')<a href="{{ route('panel.service_prices.index') }}" class="btn-link !px-0">{{ $f('mine_link') }}</a>@endallowed</p>
            @else
                <p class="mt-2 flex flex-wrap gap-2">@foreach ($picks['rates'] as $rate)<button type="submit" name="add_rate" value="{{ $rate->getKey() }}" class="inline-flex min-h-11 items-center rounded-xl border border-gray-300 px-3 py-1 text-left text-sm hover:border-emerald-600">+ {{ $rate->name }} · {{ Money::show($rate->price_paisa) }}@if ($rate->unit) / {{ $rate->unit }}@endif</button>@endforeach</p>
            @endif
        </div>

        @if ($picks['stock'])
            <div>
                <label for="quote_find" class="text-sm font-medium">{{ $f('stock') }}</label>
                <div class="mt-1 flex gap-2"><input type="search" id="quote_find" name="find" value="{{ $picks['find'] }}" maxlength="60" placeholder="{{ $f('find') }}" class="input h-11 min-w-0 flex-1"><button type="submit" name="do" value="find" class="btn-secondary h-11">{{ $f('find_button') }}</button></div>
                @if ($picks['find'] !== '')
                    @if ($picks['items']->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ $f('found_none') }}</p>@else
                        <p class="mt-2 flex flex-wrap gap-2">@foreach ($picks['items'] as $item)<button type="submit" name="add_item" value="{{ $item->getKey() }}" class="inline-flex min-h-11 items-center rounded-xl border border-gray-300 px-3 py-1 text-left text-sm hover:border-emerald-600">+ {{ $item->name }}@if ($item->sell_price !== null) · {{ Money::show(Money::toPaisa((string) $item->sell_price)) }}@endif @if ($item->track_stock)<span class="ml-1 text-gray-500">({{ $f('in_stock', ['qty' => Display::quantity($item->stockQty())]) }})</span>@endif</button>@endforeach</p>
                    @endif
                @endif
            </div>
        @endif

        @error('lines')<p class="error">{{ $message }}</p>@enderror
        <ol class="space-y-3">
            @foreach ($lines as $i => $line)
                @php $n = "lines[$i]"; $stocked = filled($line['item'] ?? null); @endphp
                <li class="rounded-xl border border-gray-200 p-3">
                    <p class="mb-2 text-xs text-gray-500">{{ $f('line', ['n' => Display::number($i + 1)]) }}@if ($stocked) · {{ $f('from_stock') }}@endif</p>
                    <input type="hidden" name="{{ $n }}[rate]" value="{{ $line['rate'] ?? '' }}"><input type="hidden" name="{{ $n }}[item]" value="{{ $line['item'] ?? '' }}">
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-12">
                        <div class="sm:col-span-2">
                            <label for="line_{{ $i }}_kind" class="label">{{ $f('kind') }}</label>
                            <select id="line_{{ $i }}_kind" name="{{ $n }}[kind]" class="input h-11">@foreach ($f('kinds') as $k => $words)@if (! $stocked || $k === 'part')<option value="{{ $k }}" @selected(($line['kind'] ?? 'labour') === $k)>{{ $words }}</option>@endif @endforeach</select>
                        </div>
                        <div class="col-span-2 sm:col-span-4"><x-form.text :name="$n.'[name]'" :id="'line_'.$i.'_name'" :label="$f('name')" :value="$line['name'] ?? ''" maxlength="100" /></div>
                        <div class="sm:col-span-2"><x-form.text :name="$n.'[qty]'" :id="'line_'.$i.'_qty'" :label="$f('qty')" :value="$line['qty'] ?? ''" inputmode="decimal" placeholder="{{ Display::number(1) }}" autocomplete="off" /></div>
                        <div class="sm:col-span-2"><x-form.text :name="$n.'[unit]'" :id="'line_'.$i.'_unit'" :label="$f('unit')" :value="$line['unit'] ?? ''" maxlength="30" /></div>
                        <div class="sm:col-span-2"><x-form.text :name="$n.'[price]'" :id="'line_'.$i.'_price'" :label="$f('price')" :value="$line['price'] ?? ''" inputmode="decimal" autocomplete="off" /></div>
                    </div>
                </li>
            @endforeach
        </ol>
        <p class="flex flex-wrap items-center gap-3 text-sm text-gray-600"><button type="submit" name="do" value="more" class="btn-secondary h-11">{{ $f('more') }}</button> {{ $f('empty_ok') }}</p>
        <x-form.textarea name="quote_note" :label="$f('note')" maxlength="500" />
        <button type="submit" name="do" value="send" class="btn-primary h-14 w-full text-lg sm:w-auto sm:px-10">{{ $f('send') }}</button>
    </form>
</details>
