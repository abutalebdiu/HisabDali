{{-- M83.04 A new paper: look for the goods, tick them, say whom. Needs what MedReturnController::create gives. Works without javascript. Written by hand (batch 46). --}}
@php
    use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Display;
    $plain = fn (int $milli) => rtrim(rtrim(Num::format($milli, 3), '0'), '.');
    $many = count(array_unique(array_column($rows, 'store'))) > 1;
    $typed = is_array(old('rows')) ? old('rows') : [];
@endphp
<x-layouts.panel :title="__('med_returns.new')">
    <a href="{{ route('panel.med_returns.index') }}" class="btn-link !px-0">← {{ __('med_returns.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('med_returns.new') }}</h1>
    <form method="GET" action="{{ route('panel.med_returns.create') }}" class="mb-3 grid gap-2 sm:flex sm:flex-wrap" role="search">
        <input type="search" name="q" value="{{ $filters['q'] }}" class="input sm:max-w-64" placeholder="{{ __('med_returns.create.word') }}" aria-label="{{ __('med_returns.create.word') }}" maxlength="60">
        @if ($companies !== [])<select name="company" class="input sm:max-w-60" aria-label="{{ __('med_returns.fields.party_id') }}"><option value="">{{ __('med_returns.all_companies') }}</option>@foreach ($companies as $key => $label)<option value="{{ $key }}" @selected($filters['company'] === (string) $key)>{{ $label }}</option>@endforeach</select>@endif
        <button type="submit" class="btn-secondary">{{ __('med_returns.show') }}</button>
    </form>
    <p class="mb-3 text-sm text-gray-600">{{ __('med_returns.create.help', ['n' => Display::number($ahead)]) }}</p>
    @if ($rows === [])
        <p class="card text-gray-600">{{ __('med_returns.create.found_none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.med_returns.store') }}" class="space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ $formKey }}">
            @error('form')<p class="error">{{ $message }}</p>@enderror @error('rows')<p class="error">{{ $message }}</p>@enderror
            <fieldset><legend class="mb-2 font-semibold">{{ __('med_returns.create.find') }}</legend>
                <ul class="grid gap-3 lg:grid-cols-2">
                    @foreach ($rows as $row)
                        @php $lot = $row['lot']; $i = md5($lot->id.$row['store']); $on = $typed === [] ? (string) $lot->id === $filters['lot'] : ! empty($typed[$i]['on'] ?? null); $brand = $lot->good_company ?: ($companies[$lot->good_party_id] ?? null); @endphp
                        <li class="card space-y-2 text-sm">
                            <input type="hidden" name="rows[{{ $i }}][lot_id]" value="{{ $lot->id }}"><input type="hidden" name="rows[{{ $i }}][store_id]" value="{{ $row['store'] }}">
                            <label class="flex items-start gap-3"><input type="checkbox" name="rows[{{ $i }}][on]" value="1" class="mt-0.5 h-6 w-6" @checked($on) aria-label="{{ __('med_returns.create.tick') }}: {{ $lot->item->name }}">
                                <span class="min-w-0"><span class="block font-semibold">{{ $lot->item->name }}</span>
                                    <span class="block text-gray-600">{{ __('med_returns.create.batch', ['no' => $lot->lot_no]) }} · <span @class(['text-rose-700 font-medium' => $row['over']])>{{ $lot->expires_on ? __('med_returns.create.ends', ['day' => Display::date($lot->expires_on)]) : __('med_returns.create.no_day') }}</span></span>
                                    <span class="block text-gray-600">{{ __('med_returns.create.have', ['qty' => StockQty::text($lot->item, Num::format($row['qty'], 3))]) }}@if ($many) · {{ $row['store_name'] }}@endif @if ($brand) · {{ $brand }}@endif @if ($lot->party) · {{ __('med_returns.create.from', ['name' => $lot->party->name]) }}@endif</span></span></label>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                <x-form.number :name="'rows['.$i.'][qty]'" :label="__('med_returns.fields.qty')" :value="$plain($row['qty'])" :decimals="3" />
                                <x-form.select :name="'rows['.$i.'][unit_id]'" :label="__('med_returns.fields.unit_id')" :options="$row['units']" :value="$row['unit']" />
                                <div class="col-span-2 sm:col-span-1"><x-form.select :name="'rows['.$i.'][why]'" :label="__('med_returns.fields.why')" :options="$row['over'] ? ['over' => __('med_returns.why.over')] : \Illuminate\Support\Arr::only(__('med_returns.why'), ['soon', 'spoilt'])" :value="$row['over'] ? 'over' : ($filters['q'] !== '' ? 'spoilt' : 'soon')" /></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </fieldset>
            <section class="card max-w-2xl space-y-3"><h2 class="font-semibold">{{ __('med_returns.create.whom') }}</h2>
                <div><label for="party_id" class="label">{{ __('med_returns.fields.party_id') }}</label><select id="party_id" name="party_id" class="input"><option value="">{{ __('ui.select_one') }}</option>@foreach ($parties['suppliers'] + $parties['others'] as $id => $label)<option value="{{ $id }}" @selected((is_string(old('party_id')) ? old('party_id') : $party) === (string) $id)>{{ $label }}</option>@endforeach</select>@error('party_id')<p class="error">{{ $message }}</p>@enderror</div>
                <x-form.text name="party_name" :label="__('med_returns.fields.party_name')" :value="$name" maxlength="100" />
                <x-form.date name="given_on" :label="__('med_returns.fields.given_on')" :value="$today" :max="$today" required />
                <x-form.text name="given_to" :label="__('med_returns.fields.given_to')" :help="__('med_returns.help.given_to')" maxlength="100" />
                <x-form.text name="note" :label="__('med_returns.fields.note')" maxlength="300" />
                <p class="text-sm text-gray-600">{{ __('med_returns.create.after') }}</p>
                <button type="submit" class="btn-primary w-full justify-center !py-3 sm:w-auto">{{ __('med_returns.create.save') }}</button>
            </section>
        </form>
    @endif
</x-layouts.panel>
