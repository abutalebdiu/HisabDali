{{--
    M85.03 The evening sheet: every pond with fish on one page, a few big
    fields each, saved at once. What stands there already is shown in the
    fields and can be put right. Works without javascript. The way of the
    sheet of a poultry farm (M57.02). Added by hand (batch 47). Needs $ponds,
    $cut, $empty, $day, $today, $first, $written, $may, $last, $alive, $items,
    $usedItems, $stores, $choices, $payments, $payment, $parties, $buys,
    $names, $waiting, $me.
--}}
@php
    use App\Modules\FishDaily\Support\DaySheet; use App\Modules\FishDaily\Support\Feed; use App\Modules\FishDaily\Support\FishDailySettings; use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\StockPick; use App\Modules\PoultryDaily\Support\DaySheet as PoultrySheet; use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('fish_daily.'.$k, $v); $f = fn (string $k) => __('fish_daily.fields.'.$k); $q = fn ($v) => Display::quantity($v); $n = fn ($v) => Display::number($v);
    $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString(); $chip = 'rounded-full border px-4 py-2'; $on = 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800'; $off = 'border-gray-200 bg-white text-gray-600';
    $looks = collect((array) FishDailySettings::get('looks'))->mapWithKeys(fn ($l) => [$l => $w('looks.'.$l)])->all();
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p>
    @include('fish_daily::partials.nav', ['at' => 'daily'])
    <div class="mb-4 flex flex-wrap items-end gap-2 text-sm">
        <a href="{{ route('panel.fish_daily.index') }}" @if ($day === $today) aria-current="date" @endif @class([$chip, $on => $day === $today, $off => $day !== $today])>{{ $w('today') }}</a>
        <a href="{{ route('panel.fish_daily.index', ['day' => $yesterday]) }}" @if ($day === $yesterday) aria-current="date" @endif @class([$chip, $on => $day === $yesterday, $off => $day !== $yesterday])>{{ $w('yesterday') }}</a>
        <form method="GET" action="{{ route('panel.fish_daily.index') }}" class="flex items-end gap-2"><label class="sr-only" for="pick_day">{{ $w('other_day') }}</label><input type="date" id="pick_day" name="day" value="{{ $day }}" min="{{ $first }}" max="{{ $today }}" class="input !w-auto"><button type="submit" class="btn-secondary">{{ $w('show') }}</button></form>
    </div>
    @if ($may['write'] && $ponds->count() > 1)<p class="mb-3"><a href="{{ route('panel.fish_daily.together', $day === $today ? [] : ['day' => $day]) }}" class="btn-secondary">{{ $w('together.title') }}</a></p>@endif
    @if ($cut)<p class="card mb-3 text-sm text-amber-800">{{ $w('most', ['n' => $n($cut)]) }}</p>@endif
    @if ($ponds->isEmpty())
        <div class="card max-w-2xl text-gray-600"><p>{{ $w('none') }}</p>@if ($day === $today)<p class="mt-1 text-sm">{{ $w('none_new') }}</p>@if (Route::has('panel.fish_cycles.create') && $may['manage'])<p class="mt-3"><a href="{{ route('panel.fish_cycles.create') }}" class="btn-primary">{{ __('livestock.cycle_new') }}</a></p>@endif @endif</div>
    @else
        <form method="POST" action="{{ route('panel.fish_daily.store') }}" class="space-y-4" novalidate>
            @csrf
            <input type="hidden" name="day" value="{{ $day }}">
            <h2 class="font-semibold">{{ Display::date(CarbonImmutable::parse($day)) }}</h2>
            @foreach (['day', 'rows', 'form', 'item_id', 'stock_location_id'] as $bag)@error($bag)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            @if ($may['write'])
                <section class="card grid max-w-2xl gap-3 sm:grid-cols-2"><x-form.number name="bag_kg" :label="$f('bag_kg')" :value="$choices['bag_kg']" :decimals="3" />
                    @if (count($stores) > 1)<x-form.select name="stock_location_id" :label="$f('stock_location_id')" :options="$stores" :value="array_key_first($stores)" />@endif</section>
                @if (count($stores) === 1)<input type="hidden" name="stock_location_id" value="{{ array_key_first($stores) }}">@endif
            @endif
            <div class="grid gap-4 lg:grid-cols-2">
                @foreach ($ponds as $b)
                    @php
                        $id = (string) $b->getKey(); $there = $written[$id]; $name = 'rows['.$id.']'; $old = 'rows.'.$id.'.'; $before = $last[$id] ?? null;
                        $feed = $there['feed']->first(); $source = $feed ? PoultrySheet::source($feed) : 'none'; $from = ['none' => '', 'bought' => 'bought'][$source] ?? (string) $feed->getRelation('sheetItem');
                        // Nothing written yet: the feed of the last time stands ready.
                        $feed || $before === null || $from = (string) (collect($items)->keys()->first(fn ($i) => str_starts_with($items[$i], (string) $before->detail('name', "\0").' (')) ?? '');
                        // Shown only: several of a kind, one paper of several ponds, somebody else's, or a price he may not see.
                        $lock = fn (string $k) => ! $may['write'] || ! DaySheet::single($there[$k]) || ($there[$k]->isNotEmpty() && ! $may['all'] && (string) $there[$k]->first()->created_by !== $me) || ($k === 'feed' && $source === 'bought' && ! $buys);
                        $feedSaid = fn ($r) => trim(($r->detail('name') ?? '').' '.(($kg = Feed::kilos($r)) !== null ? StockPick::amount($kg, 'kg') : StockPick::amount($r->qty, $r->unit)));
                        $text = fn (string $k) => $there[$k]->map(fn ($r) => match ($k) { 'feed' => $feedSaid($r), 'dead' => $n(-$r->heads).($r->detail('cause') ? ' ('.$r->detail('cause').')' : ''), default => trim(($r->detail('look') ? $w('looks.'.$r->detail('look')).'. ' : '').$r->detail('note', '')) })->implode(' + ');
                        $dead = $there['dead']->first(); $note = $there['note']->first(); $many = $b->kinds->count() > 1;
                        $extra = $note || $dead?->detail('cause') || $feed?->detail('morning') || collect(['note', 'look', 'cause', 'kind_id', 'morning'])->contains(fn ($k) => filled(old($old.$k)) || $errors->has($old.$k));
                    @endphp
                    <fieldset class="card !p-4">
                        <legend class="float-left mb-1 w-full"><strong class="block text-base">{{ $b->unit->asset->name }}</strong><span class="text-sm font-normal text-gray-600">{{ implode(' · ', [$b->operation->title, $w('day_n', ['n' => $n((int) $b->operation->starts_on->startOfDay()->diffInDays(CarbonImmutable::parse($day)) + 1)]), $w('alive', ['n' => $n(($alive[$id] ?? null)?->alive ?? 0)])]) }}</span></legend>
                        <div class="clear-both">@include('livestock::partials.waiting', ['waiting' => $waiting['b-'.$id] ?? [], 'short' => true])</div>
                        @error('rows.'.$id)<p class="error" role="alert">{{ $message }}</p>@enderror
                        @if ($before)<p class="mb-2 text-sm text-gray-500">{{ $w('last_feed', ['what' => $feedSaid($before).', '.Display::date($before->done_on)]) }}</p>@endif
                        @foreach (['feed', 'dead', 'note'] as $k)
                            @if (! $lock($k) && $there[$k]->isNotEmpty())<input type="hidden" name="{{ $name }}[was][{{ $k }}]" value="{{ old($old.'was.'.$k, $there[$k]->first()->getKey()) }}">@endif
                            @if ($lock($k) && $there[$k]->isNotEmpty())
                                <p class="mb-2 text-sm text-gray-700"><strong>{{ $f($k) }}:</strong> {{ $w($there[$k]->count() > 1 ? 'several' : (! DaySheet::single($there[$k]) ? 'group' : ($k === 'feed' && $source === 'bought' && ! $buys ? 'locked_money' : 'locked')), ['what' => $text($k)]) }} @foreach ($there[$k] as $r)<a href="{{ route('panel.livestock.records.show', $r) }}" class="underline">{{ $w('open') }}</a> @endforeach</p>
                            @endif
                        @endforeach
                        @if ($may['write'])
                            <div class="space-y-3">
                                @if (! $lock('feed'))
                                    @php $paid = $source === 'bought' ? $feed->getRelation('sheetPay') + ['cost' => Money::toTaka((int) $feed->cost_paisa)] : []; $options = $items + ($source === 'stock' && ! isset($items[$from]) ? [$from => (string) ($usedItems[$from] ?? $feed->detail('name', ''))] : []); $fromNow = old($old.'from', $from); @endphp
                                    <div class="grid grid-cols-[1fr_auto] items-end gap-2"><x-form.number :name="$name.'[feed]'" :label="$f('feed')" :value="$feed ? Feed::kilos($feed) : null" :decimals="3" class="text-lg" />
                                        <div><label class="sr-only" for="unit_{{ $id }}">{{ $f('unit') }}</label><select id="unit_{{ $id }}" name="{{ $name }}[unit]" class="input text-lg">@foreach ((array) $w('units') as $u => $word)<option value="{{ $u }}" @selected(old($old.'unit', 'kg') === $u)>{{ $word }}</option>@endforeach</select></div></div>
                                    @if ($options !== [] || $buys)
                                        <div><label class="label" for="from_{{ $id }}">{{ $f('from') }}</label><select id="from_{{ $id }}" name="{{ $name }}[from]" class="input"><option value="">{{ $w('from.none') }}</option>@if ($options !== [])<optgroup label="{{ $w('from.stock') }}">@foreach ($options as $item => $label)<option value="{{ $item }}" @selected($fromNow === (string) $item)>{{ $label }}</option>@endforeach</optgroup>@endif @if ($buys)<option value="bought" @selected($fromNow === 'bought')>{{ $w('from.bought') }}</option>@endif</select>@error($old.'from')<p class="error">{{ $message }}</p>@enderror</div>
                                    @endif
                                    <x-form.text :name="$name.'[name]'" :label="$f('name')" :value="($feed ?? $before)?->detail('name')" maxlength="100" list="feeds" />
                                    @if ($buys)<details @if ($source === 'bought' || $fromNow === 'bought' || $errors->has($old.'cost')) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ $w('bought_more') }}</summary><div class="mt-2 grid grid-cols-2 gap-2">@include('fish_daily::partials.pay', ['prefix' => $name, 'value' => $paid])</div></details>@endif
                                @endif
                                @if ($there['feed']->isNotEmpty())<p class="text-sm"><a href="{{ route('panel.fish_daily.together', ['pond' => $b->livestock_unit_id] + ($day === $today ? [] : ['day' => $day])) }}" class="underline">{{ $w('more_feed') }}</a></p>@endif
                                @if (! $lock('dead'))<x-form.number :name="$name.'[dead]'" :label="$f('dead')" :value="$dead ? -$dead->heads : null" :decimals="0" class="text-lg" />@endif
                                <details @if ($extra) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ $w('extra') }}</summary>
                                    <div class="mt-2 grid grid-cols-2 gap-3">
                                        @if (! $lock('feed'))<x-form.number :name="$name.'[morning]'" :label="$f('morning')" :value="$feed?->detail('morning')" :decimals="3" />@endif
                                        @if (! $lock('dead'))
                                            @if ($many)<x-form.select :name="$name.'[kind_id]'" :label="$f('kind_id')" :options="$b->kinds->pluck('name', 'id')->all()" :value="$dead?->livestock_batch_kind_id" />@endif
                                            <x-form.text :name="$name.'[cause]'" :label="$f('cause')" :value="$dead?->detail('cause')" maxlength="200" list="causes" />
                                        @endif
                                        @if (! $lock('note'))<x-form.select :name="$name.'[look]'" :label="$f('look')" :options="$looks" :value="$note?->detail('look')" /><div class="col-span-2"><x-form.text :name="$name.'[note]'" :label="$f('note')" :value="$note?->detail('note')" maxlength="300" /></div>@endif
                                    </div></details>
                            </div>
                        @endif
                        <p class="mt-3 flex flex-wrap gap-3 text-sm"><a href="{{ route('panel.fish_daily.report', ['batch' => $id]) }}" class="underline">{{ $w('nav.report') }}</a><a href="{{ route('panel.fish_daily.blank', $b) }}" target="_blank" rel="noopener" class="underline">{{ $w('blank.button') }}</a></p>
                    </fieldset>
                @endforeach
            </div>
            <datalist id="causes">@foreach ((array) $w('deaths.guess') as $word)<option value="{{ $word }}"></option>@endforeach</datalist>
            <datalist id="feeds">@foreach ($names as $word)<option value="{{ $word }}"></option>@endforeach</datalist>
            @if ($may['write'])<button type="submit" class="btn-primary w-full justify-center py-3 text-base sm:w-auto">{{ $w('save') }}</button>
                <p class="help max-w-2xl">{{ $items !== [] ? $w('store_line') : '' }} {{ $buys ? $w('bought_line') : '' }}</p>@endif
        </form>
    @endif
    @if ($empty->isNotEmpty())<p class="mt-4 max-w-2xl text-sm text-gray-600">{{ $w('pond_empty', ['names' => $empty->map(fn ($p) => $p->name)->implode(', ')]) }}@if ($may['write']) · <a href="{{ route('panel.fish_daily.care.create', ['what' => 'lime']) }}" class="underline">{{ $w('pond_empty_do') }}</a>@endif</p>@endif
    @if ($may['manage'])
        <details class="card mt-5 max-w-2xl"><summary class="cursor-pointer font-semibold">{{ $w('choices.title') }}</summary>
            <form method="POST" action="{{ route('panel.fish_daily.choices') }}" class="mt-3 space-y-3" novalidate>@csrf
                <div class="max-w-xs"><x-form.number name="bag_kg" id="choice_bag_kg" :label="$f('bag_kg')" :value="$choices['bag_kg']" :decimals="3" /></div>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="notice" value="1" class="mt-0.5 h-5 w-5" @checked($choices['notice'])> {{ $f('notice') }}</label>
                <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></form></details>
    @endif
</x-layouts.panel>
