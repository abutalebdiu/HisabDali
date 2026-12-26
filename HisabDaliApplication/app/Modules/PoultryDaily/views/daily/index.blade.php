{{--
    M57.02 The evening sheet: every running flock on one page, a few big
    fields each, saved at once. What stands there already is shown in the
    fields and can be put right. Works without javascript. Added by hand
    (batch 35). Needs $flocks, $cut, $day, $today, $first, $days, $before,
    $written, $may, $items, $usedItems, $stores, $choices, $payments, $payment,
    $parties, $waiting, $me.
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PoultryDaily\Support\DaySheet; use App\Modules\PoultryDaily\Support\FlockDays; use App\Modules\PoultryFlocks\Support\Flocks; use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('poultry_daily.'.$k, $v); $f = fn (string $k) => __('poultry_daily.fields.'.$k); $q = fn ($v) => Display::quantity($v); $n = fn ($v) => Display::number($v);
    $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString(); $chip = 'rounded-full border px-4 py-2'; $on = 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800'; $off = 'border-gray-200 bg-white text-gray-600';
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p>
    @include('poultry_flocks::partials.nav', ['at' => 'daily'])
    <div class="mb-4 flex flex-wrap items-end gap-2 text-sm">
        <a href="{{ route('panel.poultry_daily.index') }}" @if ($day === $today) aria-current="date" @endif @class([$chip, $on => $day === $today, $off => $day !== $today])>{{ $w('today') }}</a>
        <a href="{{ route('panel.poultry_daily.index', ['day' => $yesterday]) }}" @if ($day === $yesterday) aria-current="date" @endif @class([$chip, $on => $day === $yesterday, $off => $day !== $yesterday])>{{ $w('yesterday') }}</a>
        <form method="GET" action="{{ route('panel.poultry_daily.index') }}" class="flex items-end gap-2"><label class="sr-only" for="pick_day">{{ $w('other_day') }}</label><input type="date" id="pick_day" name="day" value="{{ $day }}" min="{{ $first }}" max="{{ $today }}" class="input !w-auto"><button type="submit" class="btn-secondary">{{ $w('show') }}</button></form>
    </div>
    @if ($cut)<p class="card mb-3 text-sm text-amber-800">{{ $w('most', ['n' => $n($cut)]) }}</p>@endif
    @if ($flocks->isEmpty())
        <p class="card max-w-2xl text-gray-600">{{ $w('none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.poultry_daily.store') }}" class="space-y-4" novalidate>
            @csrf
            <input type="hidden" name="day" value="{{ $day }}">
            <h2 class="font-semibold">{{ Display::date(CarbonImmutable::parse($day)) }}</h2>
            @foreach (['day', 'rows', 'form', 'item_id', 'stock_location_id'] as $bag)@error($bag)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            @if ($may['write'] && count($stores) > 1)<section class="card max-w-md"><x-form.select name="stock_location_id" :label="$f('stock_location_id')" :options="$stores" :value="array_key_first($stores)" /></section>@elseif ($stores !== [])<input type="hidden" name="stock_location_id" value="{{ array_key_first($stores) }}">@endif
            <div class="grid gap-4 lg:grid-cols-2">
                @foreach ($flocks as $b)
                    @php
                        $id = (string) $b->getKey(); $line = $days[$id][$day] ?? null; $was = $days[$id][$before] ?? null; $there = $written[$id]; $name = 'rows['.$id.']'; $old = 'rows.'.$id.'.';
                        $feed = $there['feed']->first(); $source = $feed ? DaySheet::source($feed) : 'none'; $from = ['none' => '', 'bought' => 'bought'][$source] ?? (string) $feed->getRelation('sheetItem');
                        // Shown only: several of a kind, somebody else's, or a price he may not see.
                        $lock = fn (string $k) => ! $may['write'] || $there[$k]->count() > 1 || ($there[$k]->isNotEmpty() && ! $may['all'] && (string) $there[$k]->first()->created_by !== $me) || ($k === 'feed' && $source === 'bought' && ! $may['buy']);
                        $text = fn (string $k) => match ($k) { 'feed' => $line ? FlockDays::feedText($line) : '', 'water' => $q($line['water'] ?? null).' '.__('livestock.units.litre'), 'dead' => $n($line['dead'] ?? 0), 'lost' => $n($line['lost'] ?? 0), 'weight' => __('livestock.now.kg', ['n' => $q($line['weight'] ?? null)]), default => (string) ($line['note'] ?? '') };
                        $said = $was === null ? [] : array_filter([FlockDays::feedText($was) !== '' ? $w('said.feed', ['n' => FlockDays::feedText($was)]) : null, $was['water'] !== null ? $w('said.water', ['n' => $q($was['water'])]) : null, $was['dead'] > 0 ? $w('said.dead', ['n' => $n($was['dead'])]) : null]);
                        $extra = $there['weight']->isNotEmpty() || $there['note']->isNotEmpty() || $there['lost']->isNotEmpty() || collect(['weight', 'sample', 'note', 'cause', 'lost'])->contains(fn ($k) => filled(old($old.$k)) || $errors->has($old.$k));
                    @endphp
                    <fieldset class="card !p-4">
                        <legend class="float-left mb-1 w-full"><strong class="block text-base">{{ Flocks::name($b) }}</strong><span class="text-sm font-normal text-gray-600">{{ implode(' · ', array_filter([Flocks::age($b, $day) === null ? null : __('poultry_flocks.now.day', ['n' => $n(Flocks::age($b, $day))]), __('poultry_flocks.now.alive_n', ['n' => $n($line['alive'] ?? 0)])])) }}</span></legend>
                        <div class="clear-both">@include('livestock::partials.waiting', ['waiting' => $waiting['b-'.$id] ?? [], 'short' => true])</div>
                        @error('rows.'.$id)<p class="error" role="alert">{{ $message }}</p>@enderror
                        @foreach (FlockDays::drops($line, $was) as $d)<p class="mb-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('drop.'.$d['what'], ['was' => $q($d['was']), 'now' => $q($d['now'])]) }}</p>@endforeach
                        @if ($said !== [])<p class="mb-2 text-sm text-gray-500">{{ $w('yesterday_was', ['what' => implode(', ', $said)]) }}</p>@endif
                        @foreach (['feed', 'water', 'dead', 'lost', 'weight', 'note'] as $k)
                            @if (! $lock($k) && $there[$k]->isNotEmpty())<input type="hidden" name="{{ $name }}[was][{{ $k }}]" value="{{ old($old.'was.'.$k, $there[$k]->first()->getKey()) }}">@endif
                            @if ($lock($k) && $there[$k]->isNotEmpty())
                                <p class="mb-2 text-sm text-gray-700"><strong>{{ $f($k) }}:</strong> {{ $there[$k]->count() > 1 ? $w('several', ['what' => $text($k)]) : $w($k === 'feed' && $source === 'bought' && ! $may['buy'] ? 'locked_money' : 'locked', ['what' => $text($k)]) }} @foreach ($there[$k] as $r)<a href="{{ route('panel.livestock.records.show', $r) }}" class="underline">{{ $w('open') }}</a> @endforeach</p>
                            @endif
                        @endforeach
                        @if ($may['write'])
                            <div class="space-y-3">
                                @if (! $lock('feed'))
                                    @php $bags = $feed?->unit === 'bag'; $paid = $source === 'bought' ? $feed->getRelation('sheetPay') : ['pay' => 'now', 'payment_account_id' => $payment, 'party_id' => null]; $options = $items + ($source === 'stock' && ! isset($items[$from]) ? [$from => (string) ($usedItems[$from] ?? $feed->detail('name', ''))] : []); @endphp
                                    <div class="grid grid-cols-[1fr_auto] items-end gap-2"><x-form.number :name="$name.'[feed]'" :label="$f('feed')" :value="DaySheet::shown($feed)" :decimals="3" class="text-lg" />
                                        <div><label class="sr-only" for="unit_{{ $id }}">{{ $f('unit') }}</label><select id="unit_{{ $id }}" name="{{ $name }}[unit]" class="input text-lg">@foreach ((array) $w('units') as $u => $word)<option value="{{ $u }}" @selected(old($old.'unit', $bags ? 'bag' : 'kg') === $u)>{{ $word }}</option>@endforeach</select></div></div>
                                    @if ($options !== [] || $may['buy'])
                                        <div><label class="label" for="from_{{ $id }}">{{ $f('from') }}</label><select id="from_{{ $id }}" name="{{ $name }}[from]" class="input"><option value="">{{ $w('from.none') }}</option>@if ($options !== [])<optgroup label="{{ $w('from.stock') }}">@foreach ($options as $item => $label)<option value="{{ $item }}" @selected(old($old.'from', $from) === (string) $item)>{{ $label }}</option>@endforeach</optgroup>@endif @if ($may['buy'])<option value="bought" @selected(old($old.'from', $from) === 'bought')>{{ $w('from.bought') }}</option>@endif</select>@error($old.'from')<p class="error">{{ $message }}</p>@enderror</div>
                                    @endif
                                    @if ($may['buy'])
                                        <details @if ($source === 'bought' || old($old.'from') === 'bought' || $errors->has($old.'cost')) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ $w('bought_more') }}</summary>
                                            <div class="mt-2 grid grid-cols-2 gap-2"><x-form.number :name="$name.'[cost]'" :label="$f('cost')" :value="$source === 'bought' ? Money::toTaka((int) $feed->cost_paisa) : null" />
                                                <x-form.select :name="$name.'[pay]'" :label="$f('pay')" :options="(array) $w('pays')" :value="$paid['pay']" /><x-form.select :name="$name.'[payment_account_id]'" :label="$f('payment_account_id')" :options="$payments" :value="$paid['payment_account_id'] ?? $payment" /><x-form.select :name="$name.'[party_id]'" :label="$f('party_id')" :options="$parties" :value="$paid['party_id']" /></div></details>
                                    @endif
                                @endif
                                @if ($there['feed']->isNotEmpty())<p class="text-sm"><a href="{{ route('panel.livestock.records.create', ['of' => 'b-'.$id, 'kind' => 'feed']) }}" class="underline">{{ $w('more_feed') }}</a></p>@endif
                                <div class="grid grid-cols-2 gap-3">
                                    @if (! $lock('water'))<x-form.number :name="$name.'[water]'" :label="$f('water')" :value="$there['water']->first()?->qty" class="text-lg" />@endif
                                    @if (! $lock('dead'))<x-form.number :name="$name.'[dead]'" :label="$f('dead')" :value="$there['dead']->isEmpty() ? null : -$there['dead']->first()->heads" :decimals="0" class="text-lg" />@endif
                                </div>
                                <details @if ($extra) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ $w('extra') }}</summary>
                                    <div class="mt-2 grid grid-cols-2 gap-3">
                                        @if (! $lock('weight'))<x-form.number :name="$name.'[weight]'" :label="$f('weight')" :value="$there['weight']->first()?->qty" :decimals="3" /><x-form.number :name="$name.'[sample]'" :label="$f('sample')" :value="$there['weight']->first()?->detail('sample')" :decimals="0" />@endif
                                        @if (! $lock('dead'))<x-form.text :name="$name.'[cause]'" :label="$f('cause')" :value="$there['dead']->first()?->detail('cause')" maxlength="200" list="causes" />@endif
                                        @if (! $lock('lost'))<x-form.number :name="$name.'[lost]'" :label="$f('lost')" :value="$there['lost']->isEmpty() ? null : -$there['lost']->first()->heads" :decimals="0" />@endif
                                        @if (! $lock('note'))<div class="col-span-2"><x-form.text :name="$name.'[note]'" :label="$f('note')" :value="$there['note']->first()?->detail('note')" maxlength="300" /></div>@endif
                                    </div></details>
                            </div>
                        @endif
                        <p class="mt-3 flex flex-wrap gap-3 text-sm"><a href="{{ route('panel.poultry_daily.show', $b) }}" class="underline">{{ __('poultry_flocks.do.table') }}</a>@if (in_array(Flocks::use($b), ['layer', 'breeder', 'duck'], true) && Route::has('panel.poultry_eggs.index'))<a href="{{ route('panel.poultry_eggs.index', ['day' => $day]) }}" class="underline">{{ __('poultry_flocks.do.eggs') }}</a>@endif</p>
                    </fieldset>
                @endforeach
            </div>
            <datalist id="causes">@foreach ((array) $w('deaths.guess') as $word)<option value="{{ $word }}"></option>@endforeach</datalist>
            @if ($may['write'])<button type="submit" class="btn-primary w-full justify-center py-3 text-base sm:w-auto">{{ $w('save') }}</button>
                <p class="help max-w-2xl">{{ $w('bag_help', ['n' => $q($choices['bag_kg'])]) }} {{ $items !== [] ? $w('store_line') : '' }} {{ $may['buy'] ? $w('bought_line') : '' }}</p>@endif
        </form>
    @endif
    @if ($may['manage'])
        <details class="card mt-5 max-w-2xl" @error('bag_kg') open @enderror><summary class="cursor-pointer font-semibold">{{ $w('choices.title') }}</summary>
            <form method="POST" action="{{ route('panel.poultry_daily.choices') }}" class="mt-3 space-y-3" novalidate>@csrf
                <div class="max-w-xs"><x-form.number name="bag_kg" :label="$f('bag_kg')" :value="$choices['bag_kg']" /></div>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="notice" value="1" class="mt-0.5 h-5 w-5" @checked($choices['notice'])> {{ $f('notice') }}</label>
                <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form></details>
    @endif
</x-layouts.panel>
