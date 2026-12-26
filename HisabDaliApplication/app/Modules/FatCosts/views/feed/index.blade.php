{{--
    M59.02 The feed of one day of a fattening farm (/panel/fat_costs/feed). Needs
    what dairy_costs::feed.index needs (DairyFeedController), and $lots (id, name,
    n) and $weighed (how many have a weight). Added by hand (batch 36).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\StockPick; use App\Support\Display; use App\Support\TickBox; use Carbon\CarbonImmutable;
    $url = fn (string $d) => route('panel.fat_costs.feed.index', ['day' => $d]); $next = CarbonImmutable::parse($day)->addDay()->toDateString(); $who = old('who', 'all');
    $line = fn ($f) => trim($f->name.' '.($f->qty === null ? '' : StockPick::amount($f->qty, $f->unit))); $had = $given->map(fn ($f) => mb_strtolower($f->name))->all();
    $units = collect((array) __('livestock.units'))->only(['kg', 'maund', 'bag', 'bundle'])->all(); $split = old('split', 'alike'); $open = $who === 'chosen' || $split === 'own' || $errors->hasAny(['units', 'units.*', 'shares', 'shares.*']);
    $lotNames = array_column($lots, 'name', 'id'); $whom = fn ($f) => $f->who === 'lot' ? ($lotNames[$f->fat_lot_id] ?? __('fat_costs.feed.who_was.chosen')) : __('fat_costs.feed.who_was.'.$f->who);
@endphp
<x-layouts.panel :title="__('fat_costs.feed.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $day === $today ? __('fat_costs.feed.title') : __('fat_costs.feed.title_day', ['day' => Display::date(CarbonImmutable::parse($day))]) }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('fat_costs.feed.intro') }}</p>
    @includeIf('fat_cattle::partials.nav', ['at' => 'costs'])
    <a href="{{ route('panel.fat_costs.index') }}" class="btn-link !px-0 text-sm">← {{ __('fat_costs.title') }}</a>
    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        @if ($before >= $least)<a href="{{ $url($before) }}" class="btn-secondary !py-1.5">← {{ Display::date(CarbonImmutable::parse($before)) }}</a>@endif
        @if ($day < $today)<a href="{{ $url($next) }}" class="btn-secondary !py-1.5">{{ $next === $today ? __('care_plans.today') : Display::date(CarbonImmutable::parse($next)) }} →</a>@endif
        <form method="GET" action="{{ route('panel.fat_costs.feed.index') }}" class="flex items-center gap-2"><input type="date" name="day" value="{{ $day }}" min="{{ $least }}" max="{{ $today }}" class="input !w-auto !py-1.5" aria-label="{{ __('dairy_costs.feed.other_day') }}"><button type="submit" class="btn-secondary !py-1.5">{{ __('dairy_costs.feed.see') }}</button></form>
    </div>

    <section class="card mb-4" aria-labelledby="fed"><h2 id="fed" class="font-semibold">{{ __('dairy_costs.feed.given') }}</h2>
        @if ($given->isEmpty() && $alone->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('dairy_costs.feed.none') }}</p>@endif
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($given as $f)<li class="py-2"><a href="{{ route('panel.fat_costs.feed.show', $f) }}" class="flex items-start justify-between gap-3"><span><span class="text-base font-medium">{{ $line($f) }}</span><span class="block text-gray-600">{{ __('fat_costs.feed.animals', ['n' => Display::number($f->records_count)]) }} · {{ __('dairy_costs.feed.sources.'.$f->source) }}@if ($f->by_weight) · {{ __('fat_costs.feed.by_weight') }}@endif</span></span>@if ($seesMoney && $f->records_sum_cost_paisa)<span class="shrink-0 font-medium">{{ Money::show((int) $f->records_sum_cost_paisa) }}</span>@endif</a></li>@endforeach
            @foreach ($alone as $r)<li class="py-2"><a href="{{ route('panel.livestock.records.show', $r) }}" class="flex items-start justify-between gap-3"><span><span class="font-medium">{{ trim($r->detail('name', '').' '.($r->qty === null ? '' : StockPick::amount($r->qty, $r->unit))) }}</span><span class="block text-gray-600">{{ $r->unitRow->label() }} · {{ __('fat_costs.feed.alone') }}</span></span>@if ($seesMoney && $r->cost_paisa)<span class="shrink-0 font-medium">{{ Money::show($r->cost_paisa) }}</span>@endif</a></li>@endforeach
        </ul>
    </section>

    @if ($yesterday->isNotEmpty() && $cows->isNotEmpty())
        <section class="card mb-4" aria-labelledby="fed-before"><h2 id="fed-before" class="font-semibold">{{ __('dairy_costs.feed.yesterday') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($yesterday as $f)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2"><span><span class="font-medium">{{ $line($f) }}</span> <span class="text-gray-600">· {{ $whom($f) }}</span>@if (in_array(mb_strtolower($f->name), $had, true)) <span class="block text-xs text-gray-500">{{ __('dairy_costs.feed.already') }}</span>@endif</span>
                        <form method="POST" action="{{ route('panel.fat_costs.feed.repeat') }}">@csrf<input type="hidden" name="form_key" value="{{ $repeatKey }}"><input type="hidden" name="day" value="{{ $day }}"><input type="hidden" name="feedings[]" value="{{ $f->getKey() }}"><button type="submit" class="btn-secondary !py-1">{{ __('dairy_costs.feed.again') }}</button></form></li>
                @endforeach
            </ul>
            @php $left = $yesterday->reject(fn ($f) => in_array(mb_strtolower($f->name), $had, true)); @endphp
            @if ($left->count() > 1)<form method="POST" action="{{ route('panel.fat_costs.feed.repeat') }}" class="mt-2">@csrf<input type="hidden" name="form_key" value="{{ $repeatKey }}"><input type="hidden" name="day" value="{{ $day }}">@foreach ($left as $f)<input type="hidden" name="feedings[]" value="{{ $f->getKey() }}">@endforeach<button type="submit" class="btn-primary">{{ __('dairy_costs.feed.again_all') }}</button></form>@endif
            <p class="mt-2 text-xs text-gray-500">{{ __('dairy_costs.feed.again_note') }}</p>
        </section>
    @endif

    @if ($cows->isEmpty())
        <div class="card"><p class="text-gray-600">{{ __('fat_costs.no_animals') }}</p>@if (Route::has('panel.fat_cattle.create'))@allowed('agri.livestock.unit.manage')<a href="{{ route('panel.fat_cattle.create') }}" class="btn-primary mt-3">{{ __('fat_costs.add_animal') }}</a>@endallowed @endif</div>
    @elseif ($mayWrite)
        <form method="POST" action="{{ route('panel.fat_costs.feed.store') }}" class="mb-5 max-w-3xl space-y-4" novalidate aria-labelledby="feed-form">
            @csrf<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="done_on" value="{{ $day }}">
            <h2 id="feed-form" class="text-lg font-semibold">{{ __('dairy_costs.feed.write') }}</h2>
            @foreach (['form_key', 'done_on', 'form'] as $hidden)@error($hidden)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <section class="card space-y-4">
                <x-form.text name="name" :label="__('dairy_costs.feed.name')" maxlength="100" required list="feed-names" autocomplete="off" /><datalist id="feed-names">@foreach ($names as $n)<option value="{{ $n }}"></option>@endforeach</datalist>
                <div class="grid grid-cols-2 gap-4"><x-form.number name="qty" :label="__('dairy_costs.feed.qty')" :decimals="3" /><x-form.select name="unit" :label="__('livestock.fields.unit')" :options="$units" value="kg" /></div>
                <div><p class="label">{{ __('fat_costs.feed.who') }}</p><div class="flex flex-wrap gap-2 text-sm">
                    <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="who" value="all" class="h-5 w-5" @checked($who === 'all')> {{ __('fat_costs.feed.whos.all', ['n' => Display::number($cows->count())]) }}</label>
                    @foreach ($lots as $l)@if ($l['n'] > 0)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="who" value="lot:{{ $l['id'] }}" class="h-5 w-5" @checked($who === 'lot:'.$l['id'])> {{ __('fat_costs.feed.whos.lot', ['name' => $l['name'], 'n' => Display::number($l['n'])]) }}</label>@endif @endforeach
                    <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="who" value="chosen" class="h-5 w-5" @checked($who === 'chosen')> {{ __('fat_costs.feed.whos.chosen') }}</label></div>@error('who')<p class="error">{{ $message }}</p>@enderror</div>
                <div><p class="label">{{ __('fat_costs.feed.split') }}</p><div class="flex flex-wrap gap-2 text-sm">@foreach (['alike', 'weight', 'own'] as $w)@if ($w !== 'weight' || $weighed > 0 || $split === 'weight')<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="split" value="{{ $w }}" class="h-5 w-5" @checked($split === $w)> {{ __('fat_costs.feed.splits.'.$w) }}</label>@endif @endforeach</div>
                    <p class="help">{{ $weighed > 0 && $weighed < $cows->count() ? __('fat_costs.feed.weight_some', ['n' => Display::number($cows->count() - $weighed)]) : ($weighed === 0 ? __('fat_costs.feed.weight_none') : '') }}</p>@error('split')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
                <details @if ($open) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('fat_costs.feed.shares') }}</summary>
                    <p class="my-2 text-sm text-gray-600">{{ __('fat_costs.feed.shares_help') }}</p>
                    {{ TickBox::mark('units') }}
                    <ul class="divide-y divide-gray-100">@foreach ($cows as $u)@php $uid = (string) $u->getKey(); @endphp<li class="flex items-center justify-between gap-3 py-1.5 text-sm"><label class="flex min-w-0 items-center gap-3"><input type="checkbox" name="units[]" value="{{ $uid }}" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(in_array($uid, (array) old('units', []), true))> <span>{{ $u->label() }}</span></label><input type="text" inputmode="decimal" name="shares[{{ $uid }}]" value="{{ is_scalar(old('shares.'.$uid)) ? old('shares.'.$uid) : '' }}" class="input !w-20" aria-label="{{ __('dairy_costs.feed.share') }}: {{ $u->label() }}"></li>@endforeach</ul></details>
                @foreach (['units', 'units.*', 'shares', 'shares.*'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            </section>
            @include('care_plans::partials.cost', ['units' => [], 'qtyFirst' => true, 'ask' => __('dairy_costs.feed.from')])
            <p class="text-sm text-gray-600">{{ __('dairy_costs.feed.own_help') }} {{ __('fat_costs.feed.once') }}</p>
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif

    @if ($days->isNotEmpty())
        <section aria-labelledby="fed-last"><h2 id="fed-last" class="mb-2 font-semibold">{{ __('dairy_costs.feed.last') }}</h2>
            <div class="card overflow-x-auto p-0"><table class="w-full text-left text-sm"><thead><tr class="border-b border-gray-200 text-xs text-gray-500"><th class="px-3 py-2 font-medium">{{ __('dairy_costs.feed.day') }}</th><th class="px-3 py-2 font-medium">{{ __('dairy_costs.feed.what') }}</th>@if ($seesMoney)<th class="px-3 py-2 text-right font-medium">{{ __('dairy_costs.feed.cost') }}</th>@endif</tr></thead>
                <tbody class="divide-y divide-gray-100">@foreach ($days as $on => $fs)<tr class="align-top"><td class="whitespace-nowrap px-3 py-2"><a href="{{ $url($on) }}" class="btn-link !px-0">{{ Display::date(CarbonImmutable::parse($on)) }}</a></td><td class="px-3 py-2">{{ $fs->map($line)->implode(', ') }}</td>@if ($seesMoney)<td class="whitespace-nowrap px-3 py-2 text-right">{{ ($c = (int) $fs->sum('records_sum_cost_paisa')) === 0 ? '' : Money::show($c) }}</td>@endif</tr>@endforeach</tbody></table></div></section>
    @endif
</x-layouts.panel>
