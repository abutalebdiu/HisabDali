{{-- M81.02 The provider's services and prices (/panel/service_prices): one form for all of them, then the list of labour and parts. Needs $provider (or null), $groups (services by kind), $offers (by service), $kinds (checks of its kinds, M81.10), $rates, $blank. Added by hand (batch 22). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceCatalog\Support\PriceLimits; use App\Modules\ServiceProviders\Models\ServiceRate; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('commerce.service.profile.manage');
    $plain = fn (?int $paisa) => $paisa === null ? null : preg_replace('/\.00$/', '', Money::toTaka($paisa));
    $t = fn (string $key, array $v = []) => __('service_providers.prices.'.$key, $v);
    $help = function ($item, $option) use ($t) {
        [$least, $most] = PriceLimits::range($item, $option);
        $range = match (true) {
            $least !== null && $most !== null => $t('range', ['least' => Money::show($least), 'most' => Money::show($most)]),
            $least !== null => $t('range_least', ['least' => Money::show($least)]),
            $most !== null => $t('range_most', ['most' => Money::show($most)]),
            default => null,
        };
        $hint = PriceLimits::hint($option);

        return implode(' · ', array_filter([$range, $hint === null ? null : $t('hint', ['amount' => Money::show($hint)])])) ?: null;
    };
@endphp
<x-layouts.panel :title="$t('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $t('title') }}</h1>
    <p class="mt-1 mb-3 max-w-3xl text-sm text-gray-600">{{ $t('intro') }}</p>
    @include('service_providers::partials.nav', ['at' => 'prices'])

    @if ($provider === null)
        @include('service_providers::partials.profile_first')
    @elseif ($groups->isEmpty())
        <p class="card text-gray-600">{{ $t('empty') }}</p>
    @else
        <p class="mb-4 rounded-lg bg-sky-50 px-4 py-3 text-sm text-sky-900">{{ $t('only_new') }}</p>
        @if ($errors->isNotEmpty())<p class="alert-error" role="alert">{{ $errors->first() }}</p>@endif
        <form method="POST" action="{{ route('panel.service_prices.save') }}" novalidate>
            @csrf @method('PUT')
            <fieldset @disabled(! $may)>
                @foreach ($groups as $items)
                    @php
                        $kind = $items->first()->category;
                        $on = $items->filter(fn ($i) => (bool) $offers->get((string) $i->id)?->is_on)->count();
                        $wrong = $errors->hasAny($items->flatMap(fn ($i) => ['offers.'.$i->id.'.on', 'offers.'.$i->id.'.visit', 'offers.'.$i->id.'.note', ...$i->options->map(fn ($o) => 'prices.'.$o->id)])->all());
                    @endphp
                    <details class="card mb-3" @if ($on > 0 || $wrong || $groups->count() < 3) open @endif>
                        <summary class="cursor-pointer font-semibold"><span aria-hidden="true">{{ $kind->icon }}</span> {{ $kind->label() }}@if ($on > 0) <span class="ml-1 text-sm font-normal text-emerald-700">{{ $t('chosen', ['count' => Display::number($on)]) }}</span>@endif</summary>
                        @if ($closed = $kinds->get((string) $kind->id)['closed'] ?? null)<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('service_provider_checks.prices_note.'.$closed) }} <a href="{{ route('panel.service_checks.index') }}" class="font-medium underline">{{ __('service_provider_checks.title') }}</a></p>@endif
                        <div class="mt-3 divide-y divide-gray-100">
                            @foreach ($items as $item)
                                @php $id = (string) $item->id; $offer = $offers->get($id); $prices = $offer?->prices->keyBy(fn ($p) => (string) $p->service_option_id) ?? collect(); $most = $item->isQuoted() ? PriceLimits::visitMost($item) : null; @endphp
                                <div class="py-4 first:pt-0 last:pb-0">
                                    <p class="font-medium">{{ $item->label() }}</p>
                                    <input type="hidden" name="offers[{{ $id }}][on]" value="0">
                                    <label class="mt-1 inline-flex items-center gap-2 text-sm"><input type="checkbox" name="offers[{{ $id }}][on]" value="1" @checked(old('offers.'.$id.'.on', $offer?->is_on ? '1' : '0') === '1') class="size-4 rounded border-gray-300 text-emerald-600">{{ $t('do') }}<span class="sr-only">: {{ $item->label() }}</span></label>
                                    @error('offers.'.$id.'.on')<p class="error">{{ $message }}</p>@enderror
                                    <div class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                        @if ($item->isQuoted())
                                            <x-form.number :name="'offers['.$id.'][visit]'" :id="'visit_'.$id" :label="$t('visit')" :value="$plain($offer?->visit_paisa)" :help="$t('quoted').'. '.($provider->visit_paisa === null ? $t('visit_none') : $t('visit_general', ['amount' => Money::show($provider->visit_paisa)])).($most === null ? '' : ' '.$t('range_most', ['most' => Money::show($most)]))" />
                                        @else
                                            @foreach ($item->options as $option)
                                                <x-form.number :name="'prices['.$option->id.']'" :id="'price_'.$option->id" :label="$option->label().' (৳)'.($item->price_type === 'hourly' ? ' · '.$t('per_hour') : '')" :value="$plain($prices->get((string) $option->id)?->price_paisa)" :help="$help($item, $option)" />
                                            @endforeach
                                        @endif
                                        <x-form.text :name="'offers['.$id.'][note]'" :id="'note_'.$id" :label="$t('note')" :value="$offer?->note" maxlength="250" />
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endforeach
                @if ($may)<div class="sticky bottom-0 z-10 -mx-4 mb-6 border-t border-gray-200 bg-white/95 px-4 py-3 sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:p-0"><button type="submit" class="btn-primary w-full sm:w-auto">{{ $t('save') }}</button></div>@endif
            </fieldset>
        </form>

        @include('service_members::panel.discount')
        @if ($may || $rates->isNotEmpty())
            <section id="rates" class="card" aria-labelledby="rates-title">
                <h2 id="rates-title" class="font-semibold">{{ $t('rates_title') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ $t('rates_help') }}</p>
                @error('rates')<p class="error">{{ $message }}</p>@enderror
                <form method="POST" action="{{ route('panel.service_prices.rates') }}" class="mt-4" novalidate>
                    @csrf @method('PUT')
                    <fieldset @disabled(! $may) class="space-y-4">
                        @php $rows = $rates->values()->all(); $lines = count($rows) + ($may ? $blank : 0); $categories = $groups->map(fn ($items) => $items->first()->category)->mapWithKeys(fn ($c) => [(string) $c->id => $c->label()]); @endphp
                        @for ($i = 0; $i < $lines; $i++)
                            @php $rate = $rows[$i] ?? null; $n = 'rates['.$i.']'; $k = 'rates.'.$i.'.'; @endphp
                            <div class="grid grid-cols-2 gap-2 rounded-xl border border-gray-200 p-3 lg:grid-cols-[8rem_1fr_7rem_8rem_12rem] lg:border-0 lg:p-0">
                                @if ($rate)<input type="hidden" name="{{ $n }}[id]" value="{{ $rate->id }}">@endif
                                <select name="{{ $n }}[kind]" class="input" aria-label="{{ $t('rate.kind') }}">@foreach (ServiceRate::KINDS as $kind)<option value="{{ $kind }}" @selected(old($k.'kind', $rate?->kind ?? 'labour') === $kind)>{{ $t('rate_kinds.'.$kind) }}</option>@endforeach</select>
                                <div class="col-span-2 lg:col-span-1"><input type="text" name="{{ $n }}[name]" value="{{ old($k.'name', $rate?->name) }}" maxlength="100" placeholder="{{ $t('rate.name') }}" aria-label="{{ $t('rate.name') }}" @class(['input', 'input-error' => $errors->has($k.'name')])>@error($k.'name')<p class="error">{{ $message }}</p>@enderror</div>
                                <input type="text" name="{{ $n }}[unit]" value="{{ old($k.'unit', $rate?->unit) }}" maxlength="30" placeholder="{{ $t('unit_example') }}" aria-label="{{ $t('rate.unit') }}" class="input">
                                <div><input type="text" inputmode="decimal" name="{{ $n }}[price]" value="{{ old($k.'price', Display::number($plain($rate?->price_paisa))) }}" placeholder="{{ $t('rate.price') }}" aria-label="{{ $t('rate.price') }}" @class(['input', 'input-error' => $errors->has($k.'price')])>@error($k.'price')<p class="error">{{ $message }}</p>@enderror</div>
                                <select name="{{ $n }}[category]" class="input col-span-2 lg:col-span-1" aria-label="{{ $t('rate.category') }}"><option value="">{{ $t('any_category') }}</option>@foreach ($categories as $cid => $label)<option value="{{ $cid }}" @selected(old($k.'category', (string) $rate?->service_category_id) === $cid)>{{ $label }}</option>@endforeach</select>
                            </div>
                        @endfor
                        @if ($may)<div><button type="submit" class="btn-secondary">{{ $t('rates_save') }}</button><p class="help">{{ $t('rates_more') }}</p></div>@endif
                    </fieldset>
                </form>
            </section>
        @endif
    @endif
</x-layouts.panel>
