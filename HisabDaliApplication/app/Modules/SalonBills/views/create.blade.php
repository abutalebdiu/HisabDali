{{--
    M42.03 A new bill (/panel/salon_bills/create?visit=…&party=…&q=…): the
    customer first (a page of its own load, so packages and card are known),
    then services with who did them, goods, money. "Show the total" writes
    nothing and comes back with the figures. All rows are in the page; the
    script only hides empty ones and shows the price of the list. Works
    without it. Needs BillForm::data(), $q, $found, $key, $look. Added by
    hand (batch 26).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\SalonBills\Support\BillForm; use App\Support\Display;
    $keep = array_filter(['visit' => $visit?->getKey()]);
    $shown = max(count($start), 1);
    $name = $party?->name ?? $visit?->customer_name;
@endphp
<x-layouts.panel :title="__('salon_bills.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.salon_bills.index') }}" class="btn-link !px-0">← {{ __('salon_bills.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('salon_bills.new') }}</h1>

    @if ($look)
        <section class="card mb-4 border-emerald-300 bg-emerald-50" role="status">
            <h2 class="mb-1 font-semibold">{{ __('salon_bills.figures.title') }}</h2>
            @include('salon_bills::partials.figures', ['f' => $look])
        </section>
    @endif

    <section class="card mb-4 max-w-3xl">
        <h2 class="mb-2 font-semibold">{{ __('salon_bills.customer.title') }}@if ($visit) <span class="text-sm font-normal text-gray-600">{{ __('salon_bills.customer.visit', ['n' => Display::number((int) $visit->serial)]) }}</span>@endif</h2>
        @if ($party)
            <p class="font-medium">{{ $party->name }} @unless ($visit)<a href="{{ route('panel.salon_bills.create') }}" class="ml-2 text-sm font-normal underline">{{ __('salon_bills.customer.change') }}</a>@endunless</p>
            @if ($term)<p class="text-sm text-gray-700">{{ __('salon_bills.customer.card', ['number' => Display::digits($card->number), 'date' => Display::date($card->endsOn())]) }}</p>
            @elseif ($card)<p class="text-sm text-amber-800">{{ __('salon_bills.customer.card_over', ['number' => Display::digits($card->number)]) }}</p>@endif
            @if ($usable->isNotEmpty())<p class="mt-1 text-sm text-gray-700">{{ __('salon_bills.customer.packages') }}: {{ $usable->map(fn ($l) => __('salon_bills.customer.left', ['service' => $l->service->label(), 'n' => Display::number($l->left())]))->implode(', ') }}</p>@endif
        @else
            <form method="GET" action="{{ route('panel.salon_bills.create') }}" class="flex items-end gap-2" role="search">
                @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <div class="min-w-0 flex-1"><label for="find_q" class="label">{{ __('salon_bills.customer.find') }}</label><input type="search" id="find_q" name="q" value="{{ $q }}" maxlength="60" class="input"></div>
                <button type="submit" class="btn-secondary">{{ __('salon_bills.customer.search') }}</button>
            </form>
            @if ($found === [])<p class="mt-2 text-sm text-gray-600">{{ __('salon_bills.customer.nobody') }}</p>
            @elseif ($found)<ul class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200">@foreach ($found as $id => $label)<li><a href="{{ route('panel.salon_bills.create', $keep + ['party' => $id]) }}" class="block px-3 py-2 hover:bg-gray-50">{{ $label }}</a></li>@endforeach</ul>@endif
            <p class="help">{{ __('salon_bills.customer.later_find') }}</p>
        @endif
    </section>

    <form method="POST" action="{{ route('panel.salon_bills.store') }}" class="max-w-3xl" novalidate data-salon-bill>
        @csrf
        <input type="hidden" name="form_key" value="{{ $key }}">
        @if ($visit)<input type="hidden" name="appointment_id" value="{{ $visit->getKey() }}">@endif
        @if ($party)<input type="hidden" name="party_id" value="{{ $party->getKey() }}">@error('party_id')<p class="error mb-2">{{ $message }}</p>@enderror
        @else
            <section class="card mb-4"><div class="grid gap-3 sm:grid-cols-2"><x-form.text name="new_name" :label="__('salon_bills.name')" :value="$name" maxlength="100" /><x-form.mobile name="new_mobile" :label="__('salon_bills.mobile')" /></div><p class="help">{{ __('salon_bills.customer.help') }}</p>@error('party_id')<p class="error">{{ $message }}</p>@enderror</section>
        @endif
        @error('appointment_id')<p class="error mb-2">{{ $message }}</p>@enderror

        <fieldset class="card mb-4"><legend class="float-left mb-1 w-full font-semibold">{{ __('salon_bills.services_title') }}</legend>
            <p class="help clear-both">{{ __('salon_bills.price_help') }}</p>
            @error('services')<p class="error">{{ $message }}</p>@enderror
            @for ($i = 0; $i < BillForm::ROWS; $i++)
                @php $row = $start[$i] ?? []; $what = (string) old("services.$i.what", $row['what'] ?? ''); $who = (string) old("services.$i.staff_id", $row['staff_id'] ?? ''); @endphp
                <div class="mt-3 border-t border-gray-100 pt-3" data-row @if ($i >= $shown && $what === '') data-spare @endif>
                    @if (! empty($row['line_id']))<input type="hidden" name="services[{{ $i }}][line_id]" value="{{ $row['line_id'] }}">@endif
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <div class="col-span-2"><label for="what_{{ $i }}" class="label">{{ __('salon_bills.service') }}</label>
                            <select id="what_{{ $i }}" name="services[{{ $i }}][what]" data-what @class(['input', 'input-error' => $errors->has("services.$i.service_id") || $errors->has("services.$i.what")])>
                                <option value="">{{ __('salon_bills.choose') }}</option>
                                @if ($usable->isNotEmpty())<optgroup label="{{ __('salon_bills.from_package') }}">@foreach ($usable as $line)<option value="p:{{ $line->getKey() }}" @selected($what === 'p:'.$line->getKey())>{{ __('salon_bills.package_option', ['service' => $line->service->label(), 'name' => $line->package->label(), 'n' => Display::number($line->left())]) }}</option>@endforeach</optgroup>@endif
                                @foreach ($services as $kind => $list)<optgroup label="{{ __('salon_services.kinds.'.$kind) }}">@foreach ($list as $service)<option value="{{ $service->getKey() }}" @selected($what === (string) $service->getKey())>{{ $service->label() }} · {{ $service->priceText() }}</option>@endforeach</optgroup>@endforeach
                            </select>@error("services.$i.service_id")<p class="error">{{ $message }}</p>@enderror @error("services.$i.what")<p class="error">{{ $message }}</p>@enderror</div>
                        <div><label for="who_{{ $i }}" class="label">{{ __('salon_bills.staff') }}</label>
                            <select id="who_{{ $i }}" name="services[{{ $i }}][staff_id]" class="input"><option value="">{{ __('salon_bills.staff_none') }}</option>@foreach ($staff as $id => $one)<option value="{{ $id }}" @selected($who === (string) $id)>{{ $one }}</option>@endforeach</select>@error("services.$i.staff_id")<p class="error">{{ $message }}</p>@enderror</div>
                        <x-form.number :name="'services['.$i.'][price]'" :label="__('salon_bills.price')" :value="$row['price'] ?? null" data-price />
                    </div>
                </div>
            @endfor
            <button type="button" class="btn-secondary mt-3" data-more hidden>+ {{ __('salon_bills.more') }}</button>
        </fieldset>

        @if ($goods !== [])
            <details class="card mb-4" @if (collect(old('goods', []))->contains(fn ($r) => filled($r['item_id'] ?? null)) || $errors->has('goods.*')) open @endif><summary class="cursor-pointer font-semibold">{{ __('salon_bills.goods_title') }}</summary>
                @for ($i = 0; $i < 6; $i++)
                    @php $picked = (string) old("goods.$i.item_id", ''); $who = (string) old("goods.$i.staff_id", ''); @endphp
                    <div class="mt-3 grid grid-cols-2 gap-2 border-t border-gray-100 pt-3 sm:grid-cols-5" data-row @if ($i >= 1 && $picked === '') data-spare @endif>
                        <div class="col-span-2"><label for="item_{{ $i }}" class="label">{{ __('salon_bills.item') }}</label><select id="item_{{ $i }}" name="goods[{{ $i }}][item_id]" class="input"><option value="">{{ __('salon_bills.choose') }}</option>@foreach ($goods as $id => $label)<option value="{{ $id }}" @selected($picked === (string) $id)>{{ $label }}</option>@endforeach</select>@error("goods.$i.item_id")<p class="error">{{ $message }}</p>@enderror</div>
                        <x-form.number :name="'goods['.$i.'][qty]'" :label="__('salon_bills.qty')" :value="1" />
                        <x-form.number :name="'goods['.$i.'][price]'" :label="__('salon_bills.price')" />
                        <div class="col-span-2 sm:col-span-1"><label for="seller_{{ $i }}" class="label">{{ __('salon_bills.sold_by') }}</label><select id="seller_{{ $i }}" name="goods[{{ $i }}][staff_id]" class="input"><option value="">{{ __('salon_bills.staff_none') }}</option>@foreach ($staff as $id => $one)<option value="{{ $id }}" @selected($who === (string) $id)>{{ $one }}</option>@endforeach</select></div>
                    </div>
                @endfor
                <button type="button" class="btn-secondary mt-3" data-more hidden>+ {{ __('salon_bills.more') }}</button>
            </details>
        @endif

        @if ($term)
            <section class="card mb-4 !pt-0"><input type="hidden" name="card_box" value="1"><x-form.checkbox name="use_card" :label="__('salon_bills.use_card', ['services' => Display::number($term->services_bp / 100), 'goods' => Display::number($term->goods_bp / 100)])" :checked="true" /></section>
        @endif

        <details class="card mb-4" @if (filled(old('bill_discount_value')) || filled(old('notes'))) open @endif><summary class="cursor-pointer font-semibold">{{ __('salon_bills.more_options') }}</summary>
            <div class="mt-3 grid grid-cols-2 gap-3">
                <x-form.number name="bill_discount_value" :label="__('salon_bills.bill_discount')" />
                <div><label for="bill_discount_type" class="label">&nbsp;</label><select id="bill_discount_type" name="bill_discount_type" class="input" aria-label="{{ __('salon_bills.bill_discount') }}">@foreach (['amount' => __('salon_bills.amount').' (৳)', 'percent' => __('salon_bills.percent')] as $k => $label)<option value="{{ $k }}" @selected(old('bill_discount_type') === $k)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-span-2"><x-form.text name="notes" :label="__('salon_bills.notes_label')" maxlength="200" /></div>
            </div>
        </details>
        @if (count($outlets) > 1)<section class="card mb-4"><x-form.select name="outlet_id" :label="__('salon_bills.outlet')" :options="$outlets" :value="$outletId" /></section>
        @elseif ($outletId)<input type="hidden" name="outlet_id" value="{{ $outletId }}">@endif

        @include('salon_packages::partials.pay')

        <div class="flex flex-wrap gap-2">
            <button type="submit" name="look" value="1" class="btn-secondary flex-1 sm:flex-none">{{ __('salon_bills.look') }}</button>
            <button type="submit" class="btn-primary flex-1 sm:flex-none">{{ __('salon_bills.save') }}</button>
        </div>
    </form>

    <script>
        (() => {
            const prices = {{ Js::from($prices) }};
            document.querySelectorAll('[data-more]').forEach((more) => {
                const box = more.parentElement;
                const spare = () => [...box.querySelectorAll('[data-spare]')];
                spare().forEach((row) => { row.hidden = true; });
                more.hidden = spare().length === 0;
                more.addEventListener('click', () => {
                    const row = spare()[0];
                    if (!row) return;
                    row.hidden = false; row.removeAttribute('data-spare');
                    row.querySelector('select')?.focus();
                    more.hidden = spare().length === 0;
                });
            });
            document.querySelectorAll('[data-what]').forEach((select) => {
                const price = select.closest('[data-row]').querySelector('[data-price]');
                const show = () => { const bag = select.value.startsWith('p:'); price.placeholder = prices[select.value] ?? ''; price.disabled = bag; };
                select.addEventListener('change', () => { price.value = ''; show(); });
                show();
            });
        })();
    </script>
</x-layouts.panel>
